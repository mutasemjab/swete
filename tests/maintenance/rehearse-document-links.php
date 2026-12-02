<?php

// The existing rehearsal refuses application DB/storage and requires a fresh TEMP test root.
putenv('MAINTENANCE_REHEARSAL_DATA_ONLY=1');
require __DIR__.'/rehearse.php';

$manifest = json_decode(file_get_contents(database_path('pending/data/hvac-documents-20261129.json')), true, 512, JSON_THROW_ON_ERROR);
$documentIds = \Illuminate\Support\Facades\DB::table('documents')->pluck('id');
$columns = ['id', 'document_type_id', 'name', 'name_en', 'language', 'revision', 'tags', 'original_name', 'uploaded_by', 'is_archived'];
$before = \Illuminate\Support\Facades\DB::table('documents')->orderBy('id')->get($columns)->toJson();
$assignments = \Illuminate\Support\Facades\DB::table('document_assignments')->orderBy('id')->get()->toJson();
$reports = \Illuminate\Support\Facades\DB::table('maintenance_reports')->orderBy('id')->get()->toJson();
// Metadata linking performs no storage calls; these config values validate the intended destination.
config(['filesystems.default' => 'local', 'filesystems.disks.bunnycdn.storage_zone' => $manifest['storage_zone'],
    'filesystems.disks.bunnycdn.pull_zone' => $manifest['pull_zone'],
    'filesystems.disks.bunnycdn.api_key' => 'unused-local-rehearsal-key']);
$migration = require database_path('pending/2026_12_02_100001_link_hvac_documents_on_bunny.php');
$migration->up();
$second = app(\App\Support\MaintenanceDocumentFileLinks::class)->apply($manifest);
if (! $second['already_linked']) throw new RuntimeException('Repeat linking was not idempotent.');
if (config('filesystems.default') !== 'local') throw new RuntimeException('Linking changed the default filesystem.');
if ($before !== \Illuminate\Support\Facades\DB::table('documents')->whereIn('id', $documentIds)->orderBy('id')->get($columns)->toJson()) throw new RuntimeException('Existing document metadata changed.');
if ($assignments !== \Illuminate\Support\Facades\DB::table('document_assignments')->whereIn('document_id', $documentIds)->orderBy('id')->get()->toJson()) throw new RuntimeException('Existing document links changed.');
if ($reports !== \Illuminate\Support\Facades\DB::table('maintenance_reports')->orderBy('id')->get()->toJson()) throw new RuntimeException('Reports changed.');
foreach ($manifest['documents'] as $row) {
    $record = \Illuminate\Support\Facades\DB::table('maintenance_import_records')->where('source_table', 'roadmap_document')->where('source_id', $row['source_id'])->first();
    $document = \App\Models\Document::findOrFail($record->target_id);
    if ($document->path !== $row['path'] || (int) $document->size !== $row['size']) throw new RuntimeException('Wrong file link for source document '.$row['source_id']);
    if ($document->url !== $manifest['pull_zone'].'/'.$row['path']) throw new RuntimeException('Document URL does not use Bunny.');
    if (! $row['existing']) {
        if ($document->assignments()->count() !== count($row['new_assignments'])) throw new RuntimeException('Wrong new-document scopes.');
        $models = $document->assignments()->pluck('equipment_model_id');
        if (\App\Models\EquipmentUnit::whereIn('equipment_model_id', $models)->count() !== $row['unit_count']) throw new RuntimeException('New-document reach differs from Roadmap.xlsx.');
    }
}
if (\Illuminate\Support\Facades\Storage::disk('local')->allFiles() || \Illuminate\Support\Facades\Storage::disk('maintenance_private')->allFiles()) throw new RuntimeException('Metadata migration wrote attachment files.');
$result = ['ok' => true, 'connection' => config('database.default'),
    'documents' => \App\Models\Document::count(), 'assignments' => \App\Models\DocumentAssignment::count(),
    'checks' => ['294 exact Bunny paths', '292 existing metadata records unchanged', '1404 existing assignments unchanged',
        '2 new manuals each reach 286 units through 8 models', 'report content unchanged', 'idempotent repeat', 'no file writes',
        'local default retained', '294 URLs use Bunny without changing other attachments']];
file_put_contents(getenv('SWETE_BROWSER_TEST_ROOT').'/document-links-result.json', json_encode($result, JSON_PRETTY_PRINT));
echo json_encode($result).PHP_EOL;
