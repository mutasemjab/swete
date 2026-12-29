<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\EquipmentCategory;
use App\Models\EquipmentUnit;
use App\Models\MaintenanceNotification;
use App\Models\MaintenanceReport;
use App\Models\MaintenanceVisit;
use App\Models\MaintenanceVisitType;
use App\Models\Project;
use App\Models\User;
use App\Support\FileStorage;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectMaintenanceFollowUpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'activitylog.enabled' => false,
            'filesystems.default' => 'public', 'app.url' => 'http://localhost',
            'filesystems.disks.bunnycdn.pull_zone' => null,
        ]);
        DB::purge('sqlite');
        app('url')->forceRootUrl('http://localhost');
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertExitCode(0);
        $this->seed([PermissionSeeder::class, UserSeeder::class]);
        Storage::fake('public');
        Storage::fake('local');
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->sole();
    }

    private function project(array $attributes = []): Project
    {
        return Project::create($attributes + [
            'number' => 'P-'.(Project::count() + 1), 'title' => 'Approved project',
            'created_by' => $this->user('m@gmail.com')->id, 'status' => 'active', 'is_current' => true,
        ]);
    }

    private function report(array $attributes = []): MaintenanceReport
    {
        $customer = Customer::firstOrCreate(['code' => 'FOLLOW-UP'], ['name' => 'Follow-up customer']);

        return MaintenanceReport::create($attributes + [
            'number' => 'MR-'.(MaintenanceReport::count() + 1), 'template_name' => 'Test report',
            'customer_id' => $customer->id, 'date' => '2026-12-22', 'created_by' => $this->user('khalil@gmail.com')->id,
        ]);
    }

    public function test_viewing_projects_requires_projects_view_even_for_approved_ones(): void
    {
        $project = $this->project();
        Storage::disk('public')->put('projects/photo.png', 'image-bytes');
        $attachment = $project->attachments()->create(['name' => 'Project photo', 'path' => 'projects/photo.png', 'created_by' => $project->created_by]);

        // No projects.view permission at all — blocked from both the list and the show page.
        foreach (['labban@gmail.com', 'khalil@gmail.com', 'thaer@gmail.com'] as $email) {
            $this->actingAs($this->user($email));
            $this->get(route('projects.index'))->assertForbidden();
            $this->get(route('projects.show', $project))->assertForbidden();
        }

        // Holding projects.view (without projects.edit) can read, but not edit.
        $viewer = $this->user('khalil@gmail.com');
        $viewer->givePermissionTo('projects.view');
        $this->actingAs($viewer);
        $this->get(route('projects.index'))->assertOk()->assertSee($project->number)->assertDontSee(route('projects.edit', $project), false);
        $this->get(route('projects.show', $project))->assertOk()->assertSee('Project photo');
        $this->get($attachment->url)->assertOk();
        $this->get(route('projects.edit', $project))->assertForbidden();
        $this->put(route('projects.update', $project), ['title' => 'Changed'])->assertForbidden();
        $this->post(route('projects.attachments.store', $project))->assertForbidden();
        $this->delete(route('projects.attachments.destroy', [$project, $attachment]))->assertForbidden();

        $review = $this->project(['status' => 'under_review']);
        $this->get(route('projects.show', $review))->assertForbidden();
        $this->get(route('projects.index'))->assertDontSee($review->number);
    }

    public function test_execution_dates_validate_and_cannot_bypass_project_approval(): void
    {
        $project = $this->project();
        $this->actingAs($this->user('m@gmail.com'));
        $data = ['title' => $project->title, 'status' => 'active', 'execution_start_date' => '2026-12-22', 'execution_end_date' => '2026-12-21'];
        $this->putJson(route('projects.update', $project), $data)->assertUnprocessable()->assertJsonValidationErrors('execution_end_date');
        $data['execution_end_date'] = '2026-12-29';
        $this->put(route('projects.update', $project), $data)->assertRedirect();
        $this->assertSame('2026-12-29', $project->fresh()->execution_end_date->toDateString());
        $project->update(['status' => 'under_review']);
        $this->putJson(route('projects.update', $project), $data)->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_project_notifications_target_the_team_once_and_skip_ineligible_projects(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 22)->startOfDay());
        $manager = $this->user('m@gmail.com');
        $engineer = $this->user('thaer@gmail.com');
        $inactive = User::factory()->create(['status' => false]);
        $project = $this->project([
            'manager_id' => $manager->id, 'engineer_id' => $engineer->id, 'foreman_id' => $inactive->id,
            'execution_start_date' => '2026-12-22', 'execution_end_date' => '2026-12-29',
        ]);
        foreach ([['status' => 'under_review'], ['status' => 'completed'], ['status' => 'cancelled'], ['is_current' => false], ['execution_end_date' => '2026-12-21']] as $attributes) {
            $this->project($attributes + ['execution_start_date' => '2026-12-22', 'execution_end_date' => '2026-12-29']);
        }
        $this->artisan('projects:notify-execution')->assertExitCode(0);
        $this->artisan('projects:notify-execution')->assertExitCode(0);
        $this->assertSame(4, MaintenanceNotification::count());
        $this->assertEqualsCanonicalizing([$manager->id, $engineer->id], MaintenanceNotification::distinct()->pluck('user_id')->all());
        $this->actingAs($engineer)->get(route('maintenance-notifications.index'))->assertOk()->assertSee($project->number);
        $project->update(['execution_end_date' => '2027-01-10']);
        $this->artisan('projects:notify-execution')->assertExitCode(0);
        $this->assertSame(4, MaintenanceNotification::count());
        $this->travelTo(now()->setDate(2027, 1, 3));
        $this->artisan('projects:notify-execution')->assertExitCode(0);
        $this->assertSame(6, MaintenanceNotification::count());
        $this->travelBack();
    }

    public function test_uploads_and_legacy_paths_resolve_in_a_subdirectory_without_a_storage_link(): void
    {
        app('url')->forceRootUrl('http://localhost/swete');
        $path = FileStorage::store(UploadedFile::fake()->image('photo.jpg'), 'reports');
        $url = FileStorage::url($path);
        $this->assertStringStartsWith('http://localhost/swete/files/', $url);
        $response = $this->get('http://localhost/files/'.$path)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(Storage::disk('public')->get($path), $response->streamedContent());
        $this->assertSame($url, FileStorage::url('storage/'.$path));
        $this->assertSame('https://cdn.example/photo.jpg', FileStorage::url('https://cdn.example/photo.jpg'));
        config(['filesystems.disks.bunnycdn.pull_zone' => 'https://cdn.example']);
        Storage::fake('bunnycdn', ['url' => 'https://cdn.example']);
        Storage::disk('bunnycdn')->put('old/photo.jpg', 'old-image');
        $this->assertSame('bunnycdn', FileStorage::diskFor('old/photo.jpg'));
        $this->assertSame('https://cdn.example/old/photo.jpg', FileStorage::url('old/photo.jpg'));
        $this->assertSame('public', FileStorage::diskFor($path));
        $this->get('http://localhost/files/missing.jpg')->assertNotFound();
        $this->expectException(\InvalidArgumentException::class);
        FileStorage::url('../.env');
    }

    public function test_multiple_visit_types_are_saved_and_any_required_note_is_enforced(): void
    {
        $report = $this->report();
        $visit = MaintenanceVisit::create(['customer_id' => $report->customer_id, 'created_by' => $report->created_by, 'check_in_at' => now(), 'status' => 'customer_signed']);
        $first = MaintenanceVisitType::create(['name' => 'Repair', 'status' => true, 'requires_note' => false]);
        $second = MaintenanceVisitType::create(['name' => 'Other', 'status' => true, 'requires_note' => true]);
        $this->actingAs($this->user('homran@gmail.com'));
        $data = ['visit_type_ids' => [$first->id, $second->id]];
        $this->postJson(route('maintenance-visits.classify', $visit), $data)->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->assertSame('customer_signed', $visit->fresh()->status);
        $this->post(route('maintenance-visits.classify', $visit), $data + ['note' => 'Repair and inspection'])->assertRedirect();
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $visit->fresh()->visitTypes->modelKeys());
        $this->assertSame('closed', $visit->fresh()->status);
        $this->assertTrue($second->visits()->whereKey($visit->id)->exists());
        $this->get(route('maintenance-visits.show', $visit))->assertOk()->assertSee('Repair')->assertSee('Other');
        $this->postJson(route('maintenance-visits.classify', $visit), $data)->assertUnprocessable();
    }

    public function test_coverage_is_snapshotted_and_does_not_change_with_the_equipment(): void
    {
        $report = $this->report();
        $category = EquipmentCategory::create(['name' => 'Test']);
        $maker = DB::table('equipment_manufacturers')->insertGetId(['name' => 'Test']);
        $model = DB::table('equipment_models')->insertGetId(['equipment_manufacturer_id' => $maker, 'equipment_category_id' => $category->id, 'model_number' => 'TEST']);
        $unit = EquipmentUnit::create(['name' => 'Unit', 'customer_id' => $report->customer_id, 'equipment_category_id' => $category->id, 'equipment_model_id' => $model, 'coverage_type' => 'warranty']);
        $snapshot = $this->report(['equipment_unit_id' => $unit->id]);
        $this->assertSame('warranty', $snapshot->coverage_type);
        $unit->update(['coverage_type' => 'contract']);
        $this->assertSame('warranty', $snapshot->fresh()->coverage_type);
        $this->assertSame('contract', $this->report(['equipment_unit_id' => $unit->id])->coverage_type);
        $this->actingAs($this->user('thaer@gmail.com'))->get(route('maintenance-reports.show', $snapshot))->assertOk()->assertSee($snapshot->coverage_label);
    }

    public function test_report_discussion_is_private_to_manager_engineer_and_own_technician_even_after_approval(): void
    {
        $report = $this->report(['content_status' => 'approved']);
        foreach (['homran@gmail.com', 'thaer@gmail.com', 'khalil@gmail.com'] as $email) {
            $this->actingAs($this->user($email));
            $this->get(route('maintenance-reports.discussion', $report))->assertOk();
            $this->post(route('maintenance-reports.comments.store', $report), ['body' => 'Follow up from '.$email])->assertRedirect();
        }
        $this->assertSame(3, $report->comments()->count());
        // The seeded system administrator is also marked as a maintenance manager.
        $this->assertSame(9, MaintenanceNotification::where('kind', 'report_comment')->count());
        $this->assertSame('approved', $report->fresh()->content_status);
        $outsider = User::factory()->create(['status' => true]);
        $outsider->assignRole('maintenance_technician');
        foreach ([$outsider, $this->user('labban@gmail.com')] as $user) {
            $this->actingAs($user)->get(route('maintenance-reports.discussion', $report))->assertForbidden();
            $this->post(route('maintenance-reports.comments.store', $report), ['body' => 'Unauthorized'])->assertForbidden();
        }
        $this->actingAs($outsider)->get(route('report-discussions.index'))->assertOk()->assertDontSee($report->number);
        $notification = MaintenanceNotification::first();
        $this->post(route('maintenance-notifications.read', $notification))->assertForbidden();
    }
}
