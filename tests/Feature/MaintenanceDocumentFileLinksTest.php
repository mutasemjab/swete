<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MaintenanceDocumentFileLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaintenanceDocumentFileLinksTest extends TestCase
{
    private array $manifest;
    private int $documentId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'activitylog.enabled' => false,
            'filesystems.default' => 'bunnycdn', 'filesystems.disks.bunnycdn.storage_zone' => 'test-zone',
            'filesystems.disks.bunnycdn.pull_zone' => 'https://test-zone.b-cdn.net']);
        DB::purge('sqlite');
        Storage::fake('bunnycdn');
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertExitCode(0);
        $user = User::factory()->create();
        $type = DB::table('document_types')->insertGetId(['name' => 'Manual']);
        $manufacturer = DB::table('equipment_manufacturers')->insertGetId(['name' => 'Test manufacturer']);
        $category = DB::table('equipment_categories')->insertGetId(['name' => 'Test category']);
        $model = DB::table('equipment_models')->insertGetId(['equipment_manufacturer_id' => $manufacturer,
            'equipment_category_id' => $category, 'model_number' => '42HC']);
        $this->documentId = DB::table('documents')->insertGetId(['document_type_id' => $type, 'name' => 'User edited title',
            'name_en' => 'Edited name', 'path' => '', 'original_name' => 'old.pdf', 'revision' => 'R2',
            'is_archived' => true, 'uploaded_by' => $user->id]);
        DB::table('document_assignments')->insert([
            ['document_id' => $this->documentId, 'level' => 'model', 'equipment_model_id' => $model],
            ['document_id' => $this->documentId, 'level' => 'all', 'equipment_model_id' => null],
        ]);
        $sourceHash = str_repeat('a', 64);
        $run = DB::table('maintenance_import_runs')->insertGetId(['source' => 'hvac', 'sha256' => $sourceHash,
            'mapping_sha256' => str_repeat('b', 64), 'completed_at' => now()]);
        foreach ([['core_document', 101, 'documents', $this->documentId], ['core_documenttype', 11, 'document_types', $type],
            ['core_equipmentmodel', 433, 'equipment_models', $model]] as [$source, $id, $target, $targetId]) {
            DB::table('maintenance_import_records')->insert(['run_id' => $run, 'source_table' => $source, 'source_id' => $id,
                'target_table' => $target, 'target_id' => $targetId, 'payload' => '{}']);
        }
        $sha = str_repeat('c', 64);
        $base = ['name' => 'Source title', 'name_en' => 'Source title EN', 'language' => 'en', 'revision' => '',
            'source_document_type_id' => 11, 'is_archived' => false, 'original_name' => 'manual.pdf',
            'size' => 1234, 'sha256' => $sha, 'content_type' => 'application/pdf'];
        $this->manifest = ['version' => 1, 'source' => 'hvac-documents-20261129', 'source_sha256' => $sourceHash,
            'upload_verified' => true, 'storage_zone' => 'test-zone', 'pull_zone' => 'https://test-zone.b-cdn.net',
            'actor_user_id' => $user->id, 'actor_email' => $user->email, 'documents' => [
                ['source_id' => 101, 'existing' => true, 'path' => 'documents/hvac-20261129/101-'.$sha.'.pdf', 'new_assignments' => []] + $base,
                ['source_id' => 303, 'existing' => false, 'path' => 'documents/hvac-20261129/303-'.$sha.'.pdf',
                    'new_assignments' => [['level' => 'model', 'source_id' => 433]]] + $base,
            ]];
    }

    public function test_explicit_linking_preserves_existing_metadata_and_assignments_and_reruns_without_duplicates(): void
    {
        $before = DB::table('document_assignments')->where('document_id', $this->documentId)->orderBy('id')->get()->toJson();
        $this->assertDatabaseMissing('migrations', ['migration' => '2026_12_02_100001_link_hvac_documents_on_bunny']);
        $links = new MaintenanceDocumentFileLinks();
        $this->assertSame(['already_linked' => false, 'updated' => 1, 'created' => 1], $links->apply($this->manifest));
        $this->assertTrue($links->apply($this->manifest)['already_linked']);
        $this->assertDatabaseHas('documents', ['id' => $this->documentId, 'name' => 'User edited title',
            'name_en' => 'Edited name', 'is_archived' => true, 'original_name' => 'old.pdf', 'revision' => 'R2',
            'path' => $this->manifest['documents'][0]['path']]);
        $this->assertSame($before, DB::table('document_assignments')->where('document_id', $this->documentId)->orderBy('id')->get()->toJson());
        $this->assertSame(2, DB::table('documents')->count());
        $this->assertSame(3, DB::table('document_assignments')->count());
        $this->assertSame([], Storage::disk('bunnycdn')->allFiles());
    }

    public function test_existing_file_conflict_rolls_back_every_link_and_new_document(): void
    {
        DB::table('documents')->where('id', $this->documentId)->update(['path' => 'documents/user-upload.pdf']);
        $this->manifest['documents'] = array_reverse($this->manifest['documents']);
        try {
            (new MaintenanceDocumentFileLinks())->apply($this->manifest);
            $this->fail('Existing files must not be replaced.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('will not be overwritten', $error->getMessage());
        }
        $this->assertSame(1, DB::table('documents')->count());
        $this->assertSame(2, DB::table('document_assignments')->count());
        $this->assertSame(1, DB::table('maintenance_import_runs')->count());
        $this->assertDatabaseHas('documents', ['id' => $this->documentId, 'path' => 'documents/user-upload.pdf']);
    }

    public function test_missing_model_mapping_cannot_attach_to_a_coincidentally_matching_native_id(): void
    {
        DB::table('maintenance_import_records')->where('source_table', 'core_equipmentmodel')->delete();
        try {
            (new MaintenanceDocumentFileLinks())->apply($this->manifest);
            $this->fail('A missing source mapping must stop the entire change.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('core_equipmentmodel:433', $error->getMessage());
        }
        $this->assertSame(1, DB::table('documents')->count());
        $this->assertDatabaseHas('documents', ['id' => $this->documentId, 'path' => '']);
    }

    public function test_wrong_bunny_destination_is_rejected_before_database_writes(): void
    {
        config(['filesystems.disks.bunnycdn.storage_zone' => 'another-zone']);
        $this->expectExceptionMessage('verified Bunny storage/pull zone');
        (new MaintenanceDocumentFileLinks())->apply($this->manifest);
    }
}
