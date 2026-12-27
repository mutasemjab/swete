<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerSupplierContactEmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'http://localhost',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'activitylog.enabled' => false,
        ]);
        app('url')->forceRootUrl('http://localhost');
        DB::purge('sqlite');
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertExitCode(0);
        $this->seed([PermissionSeeder::class, UserSeeder::class]);
    }

    public function test_customer_contact_email_is_saved_and_editable(): void
    {
        $admin = User::where('email', 'alaa@gmail.com')->sole();

        $this->actingAs($admin)->post(route('accounting.customers.store'), [
            'name' => 'عميل تجريبي',
            'status' => true,
            'contacts' => [
                ['name' => 'أحمد', 'phone' => '0790000000', 'email' => 'ahmad@example.com', 'job_title' => 'مدير'],
            ],
        ])->assertRedirect(route('accounting.customers.index'));

        $customer = Customer::sole();
        $this->assertSame('ahmad@example.com', $customer->contacts->sole()->email);

        $this->actingAs($admin)->put(route('accounting.customers.update', $customer), [
            'name' => $customer->name,
            'status' => true,
            'contacts' => [
                ['name' => 'أحمد', 'phone' => '0790000000', 'email' => 'new@example.com', 'job_title' => 'مدير'],
            ],
        ])->assertRedirect(route('accounting.customers.index'));

        $this->assertSame('new@example.com', $customer->fresh()->contacts->sole()->email);
    }

    public function test_supplier_contact_email_is_saved_and_rejects_invalid_format(): void
    {
        $admin = User::where('email', 'alaa@gmail.com')->sole();

        $this->actingAs($admin)->post(route('accounting.suppliers.store'), [
            'name' => 'مورد تجريبي',
            'status' => true,
            'contacts' => [
                ['name' => 'سمير', 'phone' => '', 'email' => 'samir@example.com', 'job_title' => ''],
            ],
        ])->assertRedirect(route('accounting.suppliers.index'));

        $this->assertSame('samir@example.com', Supplier::sole()->contacts->sole()->email);

        $this->actingAs($admin)->post(route('accounting.suppliers.store'), [
            'name' => 'مورد آخر',
            'status' => true,
            'contacts' => [
                ['name' => 'خالد', 'phone' => '', 'email' => 'not-an-email', 'job_title' => ''],
            ],
        ])->assertSessionHasErrors('contacts.0.email');
    }
}
