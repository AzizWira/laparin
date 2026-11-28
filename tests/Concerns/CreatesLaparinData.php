<?php

namespace Tests\Concerns;

use App\Enums\UserRole;
use App\Models\MenuItem;
use App\Models\MenuItemStock;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Str;


trait CreatesLaparinData
{
    protected function tenant(string $name = 'Gerai Uji'): Tenant
    {
        return Tenant::create(['name' => $name, 'slug' => Str::slug($name)]);
    }

    protected function tenantAccount(Tenant $tenant): User
    {
        return User::factory()->create(['role' => UserRole::Tenant, 'tenant_id' => $tenant->id]);
    }

    protected function customer(): User
    {
        return User::factory()->create(['role' => UserRole::Pelanggan]);
    }

    /** Stok null berarti menu belum diberi stok hari ini. */
    protected function menu(Tenant $tenant, ?int $stock = 10, int $price = 20000, string $name = 'Nasi Uji'): MenuItem
    {
        $item = $tenant->menuItems()->create(['name' => $name, 'slug' => Str::slug($name), 'price' => $price]);

        if ($stock !== null) {
            $this->stock($item, $stock);
        }

        return $item;
    }

    protected function stock(MenuItem $item, int $remaining, ?string $date = null): void
    {
        MenuItemStock::query()->updateOrCreate(
            ['menu_item_id' => $item->id, 'stock_date' => $date ?? MenuItem::stockDate()],
            ['remaining' => $remaining],
        );
    }

    protected function assertStock(MenuItem $item, int $remaining, ?string $date = null): void
    {
        $this->assertDatabaseHas('menu_item_stocks', [
            'menu_item_id' => $item->id,
            'stock_date' => $date ?? MenuItem::stockDate(),
            'remaining' => $remaining,
        ]);
    }

    /** Masukkan menu ke keranjang lewat route asli, lalu atur jumlah porsinya. */
    protected function addToCart(User $customer, MenuItem $item, int $quantity = 1): void
    {
        $this->actingAs($customer)->post(route('cart.add', $item));

        if ($quantity > 1) {
            $this->patch(route('cart.update', ['menu' => $item->id]), ['quantity' => $quantity]);
        }

        $this->assertSame($quantity, session('laparin.cart.quantities')[$item->id] ?? null);
    }

    /** Membuka halaman keranjang (menetapkan total yang ditinjau) dan mengembalikan token checkout. */
    protected function reviewCart(): string
    {
        $this->get(route('cart.index'))->assertOk();

        return session('laparin.cart.token');
    }
}