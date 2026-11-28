<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\MenuItem;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesLaparinData;
use Tests\TestCase;

/** Fitur wajib: CRUD tenant dan menu (harga, stok harian) serta daftar order per tenant. */
class TenantCatalogTest extends TestCase
{
    use CreatesLaparinData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        Storage::fake('public');
    }

    public function test_admin_can_create_update_and_archive_a_tenant(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

        $this->post(route('admin.tenants.store'), [
            'name' => 'Soto Pagi',
            'category' => 'Soto',
            'photo' => UploadedFile::fake()->image('soto.jpg'),
        ])->assertRedirect(route('dashboard.admin'))->assertSessionHas('status');
        $tenant = Tenant::query()->sole();

        $this->put(route('admin.tenants.update', $tenant), ['name' => 'Soto Sore', 'category' => 'Soto'])
            ->assertRedirect(route('dashboard.admin'));
        $this->assertSame('Soto Sore', $tenant->refresh()->name);

        $this->delete(route('admin.tenants.destroy', $tenant))->assertRedirect(route('dashboard.admin'));
        $this->assertSoftDeleted($tenant);
    }

    public function test_a_tenant_with_an_active_order_cannot_be_archived(): void
    {
        $tenant = $this->tenant();
        $this->customer()->orders()->create([
            'tenant_id' => $tenant->id,
            'code' => (string) Str::ulid(),
            'checkout_token' => (string) Str::uuid(),
            'stock_date' => MenuItem::stockDate(),
            'status' => OrderStatus::Diproses,
            'total' => 20000,
        ]);

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
            ->delete(route('admin.tenants.destroy', $tenant))
            ->assertSessionHasErrors('tenant');

        $this->assertNotSoftDeleted($tenant);
    }

    public function test_tenant_can_create_update_and_archive_a_menu(): void
    {
        $tenant = $this->tenant();
        $this->actingAs($this->tenantAccount($tenant));

        $this->post(route('tenant.menu.store'), [
            'name' => 'Nasi Goreng',
            'price' => '22.000',
            'initial_stock' => 12,
            'photo' => UploadedFile::fake()->image('nasi.jpg'),
        ])->assertRedirect(route('dashboard.tenant'));
        $item = MenuItem::query()->sole();
        $this->assertSame($tenant->id, $item->tenant_id);
        $this->assertEquals(22000, $item->price);
        $this->assertStock($item, 12);

        $this->put(route('tenant.menu.update', $item->id), ['name' => 'Nasi Goreng Spesial', 'price' => 25000])
            ->assertRedirect(route('dashboard.tenant'));
        $this->assertEquals(25000, $item->refresh()->price);

        $this->delete(route('tenant.menu.destroy', $item->id))->assertRedirect(route('dashboard.tenant'));
        $this->assertSoftDeleted($item);
    }

    public function test_daily_stock_can_be_set_but_never_below_zero(): void
    {
        $tenant = $this->tenant();
        $item = $this->menu($tenant, stock: 8);
        $this->actingAs($this->tenantAccount($tenant));

        $this->patch(route('tenant.menu.stock', ['menu' => $item->id]), ['remaining' => -1])
            ->assertSessionHasErrors('remaining');
        $this->assertStock($item, 8);

        $this->patch(route('tenant.menu.stock', ['menu' => $item->id]), ['remaining' => 0])
            ->assertRedirect(route('dashboard.tenant'));
        $this->assertStock($item, 0);
    }

    public function test_tenant_cannot_touch_another_tenants_menu(): void
    {
        $item = $this->menu($this->tenant('Gerai Satu'), stock: 8);
        $this->actingAs($this->tenantAccount($this->tenant('Gerai Dua')));

        $this->patch(route('tenant.menu.stock', ['menu' => $item->id]), ['remaining' => 0])->assertNotFound();
        $this->delete(route('tenant.menu.destroy', $item->id))->assertNotFound();

        $this->assertStock($item, 8);
        $this->assertNotSoftDeleted($item);
    }

    public function test_each_tenant_only_sees_its_own_orders(): void
    {
        $mine = $this->tenant('Gerai Satu');
        $other = $this->tenant('Gerai Dua');
        $orders = [];

        foreach ([$mine, $other] as $tenant) {
            $orders[] = $this->customer()->orders()->create([
                'tenant_id' => $tenant->id,
                'code' => (string) Str::ulid(),
                'checkout_token' => (string) Str::uuid(),
                'stock_date' => MenuItem::stockDate(),
                'status' => OrderStatus::Pending,
                'total' => 20000,
            ]);
        }
        [$own, $foreign] = $orders;

        $this->actingAs($this->tenantAccount($mine));
        $this->get(route('tenant.orders.index'))->assertOk()
            ->assertSee($own->code)->assertDontSee($foreign->code);
        $this->get(route('tenant.orders.show', ['code' => $foreign->code]))->assertNotFound();
    }

    public function test_reseeding_on_container_restart_keeps_the_sold_stock(): void
    {
        $this->seed(CatalogSeeder::class);
        $item = MenuItem::query()->where('slug', 'nasi-ayam-sambal')->sole();
        $this->stock($item, 3);

        $this->seed(CatalogSeeder::class);

        $this->assertStock($item, 3);
        $this->assertDatabaseCount('tenants', 2);
        $this->assertDatabaseCount('menu_items', 4);
    }
}