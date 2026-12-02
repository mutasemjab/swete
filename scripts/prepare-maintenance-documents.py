"""Validate Roadmap.xlsx and prepare document upload/link metadata; never execute SQL."""
import argparse
import collections
import gzip
import hashlib
import io
import json
from pathlib import Path, PurePosixPath
import re
import sys
import xml.etree.ElementTree as ET
import zipfile

NS = {'s': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
REL = '{http://schemas.openxmlformats.org/officeDocument/2006/relationships}id'


def workbook(raw):
    sheets = {}
    with zipfile.ZipFile(io.BytesIO(raw)) as archive:
        strings = []
        if 'xl/sharedStrings.xml' in archive.namelist():
            strings = [''.join(t.text or '' for t in item.findall('.//s:t', NS))
                       for item in ET.fromstring(archive.read('xl/sharedStrings.xml'))]
        rels = {r.attrib['Id']: r.attrib['Target'] for r in ET.fromstring(archive.read('xl/_rels/workbook.xml.rels'))}
        for sheet in ET.fromstring(archive.read('xl/workbook.xml')).find('s:sheets', NS):
            target = rels[sheet.attrib[REL]]
            path = target.lstrip('/') if target.startswith('/') else 'xl/' + target
            rows = []
            for row in ET.fromstring(archive.read(path)).findall('s:sheetData/s:row', NS):
                cells = {}
                for cell in row:
                    if cell.find('s:f', NS) is not None:
                        raise ValueError('Formula in roadmap; use literal source data')
                    value = cell.findtext('s:v', default='', namespaces=NS)
                    if cell.attrib.get('t') == 's':
                        value = strings[int(value)]
                    elif cell.attrib.get('t') == 'inlineStr':
                        value = ''.join(t.text or '' for t in cell.findall('.//s:t', NS))
                    cells[re.sub(r'\d+', '', cell.attrib['r'])] = value
                if any(cells.values()):
                    rows.append(cells)
            headers = rows[0]
            sheets[sheet.attrib['name']] = [{name: r.get(col, '') for col, name in headers.items()} for r in rows[1:]]
    return sheets


def prepare(archive_path, package_path, output):
    if output.exists():
        raise ValueError('Output must be new; no existing plans are overwritten')
    raw = gzip.decompress((package_path / 'data.json.gz').read_bytes())
    source_hash = hashlib.sha256(raw).hexdigest()
    if source_hash != json.loads((package_path / 'manifest.json').read_text())['sha256']:
        raise ValueError('Source data checksum mismatch')
    source = json.loads(raw)
    tables = {name: {int(r['id']): r for r in rows} for name, rows in source['tables'].items()}
    clients, units = tables['core_client'], tables['core_unit']
    names = collections.defaultdict(set)
    for uid, unit in units.items():
        client = clients[int(unit['client_id'])]
        for name in [unit['name_en'], unit['name_ar']]:
            for customer in [client['name_en'], client['name_ar']]:
                if name and customer:
                    names[(name, customer)].add(uid)
    old_docs = tables['core_document']
    with zipfile.ZipFile(archive_path) as archive:
        files = {e.filename: e for e in archive.infolist() if not e.is_dir()}
        if len(archive.namelist()) != len(set(archive.namelist())):
            raise ValueError('Duplicate ZIP entry')
        for name in archive.namelist():
            p = PurePosixPath(name)
            if p.is_absolute() or '..' in p.parts or '\\' in name or ':' in name:
                raise ValueError('Unsafe archive path')
        roadmap_raw = archive.read('Roadmap.xlsx')
        roadmap = workbook(roadmap_raw)
        docs = {int(r['ID']): r for r in roadmap['Documents']}
        if len(docs) != len(roadmap['Documents']) or set(old_docs) - set(docs):
            raise ValueError('Duplicate or missing document IDs')
        by_file = {r['File in zip']: doc_id for doc_id, r in docs.items()}
        if set(files) != set(by_file) | {'Roadmap.xlsx'} or len(by_file) != len(docs):
            raise ValueError('Roadmap files do not exactly match ZIP entries')
        scopes = collections.defaultdict(set)
        coverage = collections.defaultdict(set)
        for row in roadmap['Units and documents']:
            if not row['File in zip']:
                continue
            candidates = names[(row['Unit'], row['Client'])]
            if len(candidates) != 1:
                raise ValueError('Ambiguous/missing unit in roadmap: ' + row['Unit'])
            unit_id = next(iter(candidates))
            unit = units[unit_id]
            doc_id = by_file[row['File in zip']]
            level = {'Specific Equipment Unit': 'unit', 'All Units of a Model': 'model', 'Equipment Subtype': 'subtype'}[row['Linked by']]
            target = unit_id if level == 'unit' else int(unit[level + '_id'])
            scopes[doc_id].add((level, target))
            coverage[doc_id].add(unit_id)
        mime = {'.pdf': 'application/pdf', '.xlsx': 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                '.docx': 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'}
        records = []
        for doc_id, row in docs.items():
            old = old_docs.get(doc_id)
            if old:
                for column, key in [('Document', 'name_en'), ('Arabic name', 'name_ar'), ('Language', 'language'), ('Revision', 'revision')]:
                    if row[column] != old[key]:
                        raise ValueError(f'Document {doc_id} has changed {column}; review before linking')
                if (row['Archived'] == 'Yes') != (old['is_archived'] == 't'):
                    raise ValueError(f'Document {doc_id} archive state changed')
            path = row['File in zip']
            ext = PurePosixPath(path).suffix.lower()
            digest = hashlib.sha256()
            with archive.open(path) as stream:
                while block := stream.read(1024 * 1024):
                    digest.update(block)
            sha = digest.hexdigest()
            if old:
                old_path = 'files/' + old['file'].removeprefix('files/')
                if sha != source['files'][old_path]['sha256'] or files[path].file_size != int(old['size']):
                    raise ValueError(f'Document {doc_id} binary changed; review replacement')
            type_ids = [tid for tid, t in tables['core_documenttype'].items() if row['Type'] in [t['name_en'], t['name_ar']]]
            if len(type_ids) != 1:
                raise ValueError(f'Document {doc_id} type is not uniquely mapped')
            if int(row['Units it applies to']) != len(coverage[doc_id]):
                raise ValueError(f'Document {doc_id} reach count differs from roadmap')
            assignments = sorted(scopes[doc_id])
            if old:
                # Do not rewrite existing links. Check every roadmap link is supported by the source assignments.
                existing = {(r['level'], int(r[r['level']+'_id'])) for r in source['tables']['core_documentassignment']
                            if int(r['document_id']) == doc_id and r['level'] in ['unit', 'model', 'subtype']}
                if set(assignments) - existing:
                    raise ValueError(f'Document {doc_id} has new assignments requiring review')
            records.append({'source_id': doc_id, 'existing': old is not None, 'name': row['Arabic name'] or row['Document'],
                            'name_en': row['Document'], 'language': row['Language'], 'revision': row['Revision'],
                            'source_document_type_id': type_ids[0], 'is_archived': row['Archived'] == 'Yes',
                            'archive_path': path, 'original_name': old['original_name'] if old else PurePosixPath(path).name,
                            'path': f'documents/hvac-20261129/{doc_id}-{sha}{ext}', 'size': files[path].file_size,
                            'sha256': sha, 'content_type': mime[ext], 'unit_count': len(coverage[doc_id]),
                            'new_assignments': [] if old else [{'level': level, 'source_id': target} for level, target in assignments]})
    manifest = {'version': 1, 'source': 'hvac-documents-20261129', 'source_sha256': source_hash,
                'archive_name': archive_path.name, 'roadmap_sha256': hashlib.sha256(roadmap_raw).hexdigest(),
                'documents': records}
    output.parent.mkdir(parents=True, exist_ok=True)
    output.write_text(json.dumps(manifest, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    print(json.dumps({'documents': len(records), 'bytes': sum(r['size'] for r in records),
                      'existing_verified': sum(r['existing'] for r in records),
                      'new': [r for r in records if not r['existing']], 'manifest': str(output)}, ensure_ascii=False, indent=2))


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8')
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('archive', type=Path)
    parser.add_argument('source_package', type=Path)
    parser.add_argument('output_manifest', type=Path)
    args = parser.parse_args()
    prepare(args.archive, args.source_package, args.output_manifest)
