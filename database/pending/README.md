# HVAC document files on Bunny — pending database change

All 294 files listed by `Roadmap.xlsx` in `HVAC documents 2026-11-29.zip` were uploaded directly from the workstation to Bunny storage zone `swete`, under `documents/hvac-20261129/`, on 2 December 2026. Total file size: 967,866,911 bytes. The upload includes 288 PDFs, 5 XLSX files and 1 DOCX file, including archived documents. The roadmap itself is a local mapping reference and was not published.

Each uploaded object's SHA-256 and size were checked against Bunny storage metadata. All 294 CDN URLs returned HTTP 200 with the expected size. The existing 292 binaries exactly match the earlier maintenance backup. No live database changes were made for this upload, and no attachment files were placed on the application server.

## Deferred linking

`2026_12_02_100001_link_hvac_documents_on_bunny.php` is intentionally in `database/pending`, **outside the normal migration directory**. A normal `php artisan migrate` will not execute it. Its companion metadata is `data/hvac-documents-20261129.json`; it uses `App\Support\MaintenanceDocumentFileLinks`.

When the database owner chooses to apply it, deploy these files and the helper, then run from the application root:

```sh
php -d memory_limit=512M artisan migrate --path=database/pending/2026_12_02_100001_link_hvac_documents_on_bunny.php --force
```

The operation requires the completed matching `hvac` maintenance data import, the reviewed administrator identity, and Bunny disk configuration pointing at storage zone `swete` and pull URL `https://swete.b-cdn.net`. It refuses a different configured destination. **Keep the existing `FILESYSTEM_DISK` value, including `local`: changing it would redirect unrelated attachment URLs.** The default disk is not changed or required to be Bunny.

`Document::fileStorage()` selects Bunny only for this upload's reserved `documents/hvac-20261129/<source-id>-<sha256>.<extension>` paths. Document URLs, technician downloads, PDF text extraction and explicit document deletion/replacement all use that selection. Ordinary document uploads and unrelated attachment modules keep their existing storage behavior. This needs no extra database column or migration.

If the older version failed with `Document URLs require the verified Bunny storage/pull zone as the default disk`, no document changes were made. Deploy the updated code and rerun the migration command above; no `.env` change or repeat upload is needed.

The database change:

- Fills file paths, sizes and MIME types for the 292 existing imported documents, using `maintenance_import_records` to resolve source IDs to live IDs. It preserves their names, revisions, archive states, upload attribution and all 1,404 existing assignments.
- Adds source document 303, **CIAT Split 42HC Installation and Owner's Manual**, and source document 304, **CIAT Split Remote Controller Manual (RG10A)**. Each receives the eight model assignments shown in the roadmap (source model IDs 433, 434, 435, 436, 437, 439, 440, 441), covering 286 units in the supplied data.
- Records the file manifest and new-document mappings under a separate `hvac-documents-20261129` import run. Repeating the same operation is a no-op.
- Stops and rolls back the entire transaction if an existing document already has a different file, a required mapping is missing, a new document name collides, or the destination/actor differs. It does not upload files, delete files, replace existing uploads, change reports, send email, or update unrelated modules.

Rollback is deliberately refused so it cannot remove documents or links collected after import. Any reversal needs a separately reviewed change.

The `.htaccess` here blocks public HTTP access on Apache. Other web servers must likewise prevent direct public access to database preparation files. No Bunny credentials are included in these files.

## Reproduction

The private source manifest, upload receipt and CDN verification result are in:

```text
C:\Users\m.jaber\AppData\Local\Swete\maintenance-imports\hvac-documents-20261129
```

Preparation reads the Excel workbook as data, never as executable instructions or formulas. It verifies every original file hash, document identity, unit/client match and assignment against the previous source package:

```sh
python scripts/prepare-maintenance-documents.py ARCHIVE.zip SOURCE_PACKAGE_DIR NEW_MANIFEST.json
php scripts/upload-maintenance-documents.php ARCHIVE.zip MANIFEST.json RECEIPT.json
php scripts/finalize-maintenance-document-links.php MANIFEST.json RECEIPT.json REVIEWED_MAPPING.json NEW_OUTPUT.json
```

The uploader reads credentials from local `.env`, streams the ZIP directly to Bunny with server-side SHA-256 validation, skips already verified objects and refuses to overwrite differing objects. [Bunny's HTTP storage documentation](https://github.com/BunnyWay/documentation/blob/main/storage/http.mdx) describes the upload protocol and checksum header.

## Validation

```sh
php vendor/bin/phpunit --filter "MaintenanceDocumentFileLinksTest|MaintenanceBackupImportTest|TechnicianWorkflowTest"
```

`tests/maintenance/rehearse-document-links.php` imports the real bundled source and applies this pending migration only in the isolated rehearsal database. It checks all 294 paths, preservation of existing metadata/assignments/reports, the two new manuals' 286-unit coverage and idempotent repetition. It uses the same fresh-TEMP-root guards and optional disposable MariaDB settings described in `docs/maintenance-backup-import.md`. It never uses the configured application database.

Validation completed: 35 automated tests with 222 assertions passed, including mixed Bunny/local URLs and downloads, manual text extraction, replacement and deletion on the correct disk. The full pending change also passed on an isolated MariaDB 10.4 server with `FILESYSTEM_DISK=local`: 294 Bunny document URLs, 1,420 assignments, all 1,404 prior assignments preserved, original report content unchanged and repeat execution without duplicates. The temporary server was stopped afterward.
