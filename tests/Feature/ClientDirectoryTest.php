<?php

namespace Tests\Feature;

use App\Models\ClientExtraField;
use App\Models\CustomerGroup;
use App\Models\SupplierGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ClientDirectoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'activitylog.enabled' => false,
            'app.url' => 'http://localhost',
        ]);
        DB::purge('sqlite');
        app('url')->forceRootUrl('http://localhost');
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertExitCode(0);
        $user = User::factory()->create(['status' => true]);
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'clients.view', 'guard_name' => 'web']));
        $this->actingAs($user);
    }

    public static function directories(): array
    {
        return [
            'customers' => ['customer', CustomerGroup::class],
            'suppliers' => ['supplier', SupplierGroup::class],
        ];
    }

    /** @dataProvider directories */
    public function test_search_group_filter_and_read_only_details(string $type, string $groupClass): void
    {
        $list = $type.'s';
        $index = 'accounting.'.$list.'.index';
        $groups = 'accounting.'.$type.'-groups';
        $group = $groupClass::create(['name' => 'المنطقة الشمالية', 'name_en' => 'Northern region']);
        $child = $groupClass::create(['name' => 'فرع', 'parent_id' => $group->id]);
        $empty = $groupClass::create(['name' => 'Empty group']);
        $record = $group->$list()->create([
            'name' => 'شركة النور', 'name_en' => 'Light Company', 'code' => 'IN-001', 'phone' => '0790000555',
            'personal_id_path' => 'private-id.png',
        ] + ($type === 'customer'
            ? ['password' => 'portal-secret', 'shipping_city' => 'عمّان']
            : ['shipping_instruction' => '<p>Insured shipping</p>']));
        $record->contacts()->create(['name' => 'Contact One', 'email' => 'contact@example.test']);
        $field = ClientExtraField::create(['entity_type' => $type, 'label_ar' => 'فرع الشركة']);
        $record->extraFieldValues()->create(['entity_type' => $type, 'field_id' => $field->id, 'value' => 'Branch 100']);
        $group->$list()->create(['name' => 'آخر', 'code' => 'IN-002', 'status' => false]);
        $child->$list()->create(['name' => 'شركة أخرى', 'code' => 'CHILD-001']);
        $record->newQuery()->create(['name' => 'شركة مستقلة', 'code' => 'FREE-001']);

        foreach (['Northern', 'الشمالية'] as $term) {
            $this->get(route($index, ['search' => $term]))->assertOk()
                ->assertSee('IN-001')->assertSee('IN-002')->assertDontSee('CHILD-001')->assertDontSee('FREE-001');
        }
        $filters = ['search' => 'شركة', 'group_id' => $group->id];
        $show = 'accounting.'.$list.'.show';
        $this->get(route($index, $filters))->assertOk()->assertSee('IN-001')->assertDontSee('IN-002')
            ->assertDontSee('CHILD-001')->assertDontSee('FREE-001')->assertSee(route($show, $record));
        $this->get(route($index, ['group_id' => 'none']))->assertOk()->assertSee('FREE-001')->assertDontSee('IN-001');
        $this->get(route($show, [$record] + $filters))->assertOk()->assertSee('contact@example.test')
            ->assertSee('Branch 100')->assertSee($type === 'customer' ? 'عمّان' : 'Insured shipping')
            ->assertDontSee('portal-secret')->assertDontSee('private-id.png')
            ->assertSee(route($index, $filters))->assertSee(route($groups.'.show', $group));

        $this->get(route($groups.'.index'))->assertOk()->assertSee(route($groups.'.show', $group));
        $this->get(route($groups.'.show', $group))->assertOk()
            ->assertSee('IN-001')->assertSee('IN-002')->assertDontSee('CHILD-001')->assertDontSee('FREE-001')
            ->assertSee(route($groups.'.show', $child))->assertSee(route($show, $record));
        $this->get(route($groups.'.show', $empty))->assertOk()->assertSee(__('accounting.no_group_'.$list));

        $this->actingAs(User::factory()->create(['status' => true]));
        $this->get(route($show, $record))->assertForbidden();
        $this->get(route($groups.'.show', $group))->assertForbidden();
    }

    /** @dataProvider directories */
    public function test_group_page_contains_every_member_and_index_paging_keeps_filters(string $type, string $groupClass): void
    {
        $group = $groupClass::create(['name' => 'Industrial']);
        $relation = $type.'s';
        foreach (range(1, 21) as $number) {
            $group->$relation()->create(['name' => 'Example', 'code' => sprintf('MEM-%02d', $number)]);
        }

        $filters = ['search' => 'Example', 'group_id' => $group->id];
        $index = 'accounting.'.$relation.'.index';
        $next = route($index, $filters + ['page' => 2]);
        $this->get(route($index, $filters))->assertOk()->assertSee('MEM-01')->assertDontSee('MEM-21')->assertSee($next);
        $this->get($next)->assertOk()->assertSee('MEM-21')->assertDontSee('MEM-01');
        $this->get(route('accounting.'.$type.'-groups.show', $group))
            ->assertOk()->assertSee('MEM-01')->assertSee('MEM-21')->assertViewHas('members', fn ($members) => $members->count() === 21);
    }
}
