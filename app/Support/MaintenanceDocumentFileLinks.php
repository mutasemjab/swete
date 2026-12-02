<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Explicit document-file linking only; no uploads, deletes, emails or implicit migration. */
class MaintenanceDocumentFileLinks
{
    public function apply(array $manifest): array
    {
        if (($manifest['version'] ?? null) !== 1 || ($manifest['source'] ?? null) !== 'hvac-documents-20261129'
            || empty($manifest['upload_verified'])) throw new RuntimeException('Use the verified document upload manifest.');
        if (config('filesystems.default') !== 'bunnycdn'
            || config('filesystems.disks.bunnycdn.storage_zone') !== $manifest['storage_zone']
            || rtrim(config('filesystems.disks.bunnycdn.pull_zone', ''), '/') !== $manifest['pull_zone']) {
            throw new RuntimeException('Document URLs require the verified Bunny storage/pull zone as the default disk.');
        }
        $json = fn ($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $hash = hash('sha256', $json($manifest));
        $baseline = DB::table('maintenance_import_runs')->where('source', 'hvac')->first();
        if (! $baseline || ! $baseline->completed_at || $baseline->sha256 !== $manifest['source_sha256']) {
            throw new RuntimeException('The matching maintenance data import must be completed first.');
        }
        $previous = DB::table('maintenance_import_runs')->where('source', $manifest['source'])->first();
        if ($previous) {
            if ($previous->sha256 !== $hash || ! $previous->completed_at) throw new RuntimeException('A different document-link import exists; review before proceeding.');
            return ['already_linked' => true, 'updated' => 0, 'created' => 0];
        }
        $actor = DB::table('users')->where('id', $manifest['actor_user_id'])->first();
        if (! $actor || strcasecmp($actor->email, $manifest['actor_email']) !== 0) throw new RuntimeException('Document import actor identity differs.');

        return DB::transaction(function () use ($manifest, $baseline, $hash, $json) {
            // The unique source key serializes concurrent attempts. All metadata changes roll back on conflict.
            $runId = DB::table('maintenance_import_runs')->insertGetId(['source' => $manifest['source'], 'sha256' => $hash,
                'mapping_sha256' => $hash]);
            $maps = DB::table('maintenance_import_records')->where('run_id', $baseline->id)
                ->whereIn('source_table', ['core_document', 'core_documenttype', 'core_equipmentmodel'])
                ->get(['source_table', 'source_id', 'target_table', 'target_id'])->groupBy('source_table');
            $target = function (string $source, int $sourceId, string $table) use ($maps): int {
                $rows = $maps->get($source, collect())->where('source_id', $sourceId)->where('target_table', $table);
                if ($rows->count() !== 1 || ! DB::table($table)->where('id', $rows->first()->target_id)->exists()) {
                    throw new RuntimeException('Missing/ambiguous imported reference '.$source.':'.$sourceId);
                }
                return (int) $rows->first()->target_id;
            };
            $updated = $created = 0;
            $seen = [];
            foreach ($manifest['documents'] as $row) {
                $sourceId = (int) $row['source_id'];
                if (isset($seen[$sourceId]) || ! preg_match('/^[a-f0-9]{64}$/D', $row['sha256'])
                    || ! preg_match('#^documents/hvac-20261129/'.$sourceId.'-'.$row['sha256'].'\.(pdf|xlsx|docx)$#D', $row['path'])) {
                    throw new RuntimeException('Invalid or repeated document destination.');
                }
                $seen[$sourceId] = true;
                if ($row['existing']) {
                    $id = $target('core_document', $sourceId, 'documents');
                    $document = DB::table('documents')->where('id', $id)->lockForUpdate()->first();
                    if ($document->path && $document->path !== $row['path']) {
                        throw new RuntimeException('Document '.$sourceId.' already has a file; it will not be overwritten.');
                    }
                    DB::table('documents')->where('id', $id)->update(['path' => $row['path'], 'size' => $row['size'],
                        'content_type' => $row['content_type'], 'updated_at' => now()]);
                    // Existing names, archive flags, upload attribution and every assignment remain unchanged.
                    $updated++;
                } else {
                    if (DB::table('documents')->where('name', $row['name'])->orWhere('name_en', $row['name_en'])->exists()) {
                        throw new RuntimeException('New source document '.$sourceId.' has an existing name; review to avoid duplicates.');
                    }
                    $id = DB::table('documents')->insertGetId([
                        'document_type_id' => $target('core_documenttype', $row['source_document_type_id'], 'document_types'),
                        'name' => $row['name'], 'name_en' => $row['name_en'], 'language' => $row['language'],
                        'revision' => $row['revision'], 'tags' => '', 'path' => $row['path'],
                        'original_name' => $row['original_name'], 'content_type' => $row['content_type'], 'size' => $row['size'],
                        'is_archived' => $row['is_archived'], 'uploaded_by' => $manifest['actor_user_id'],
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    foreach ($row['new_assignments'] as $assignment) {
                        if ($assignment['level'] !== 'model') throw new RuntimeException('Unreviewed document assignment scope.');
                        DB::table('document_assignments')->insert([
                            'document_id' => $id, 'level' => 'model',
                            'equipment_model_id' => $target('core_equipmentmodel', $assignment['source_id'], 'equipment_models'),
                            'created_by' => $manifest['actor_user_id'], 'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                    $created++;
                }
                DB::table('maintenance_import_records')->insert(['run_id' => $runId, 'source_table' => 'roadmap_document',
                    'source_id' => $sourceId, 'target_table' => 'documents', 'target_id' => $id, 'payload' => $json($row)]);
            }
            DB::table('maintenance_import_runs')->where('id', $runId)->update(['completed_at' => now()]);
            return ['already_linked' => false, 'updated' => $updated, 'created' => $created];
        });
    }
}
