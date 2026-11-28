<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesLaparinData;
use Tests\TestCase;

/** Aturan bisnis: stok berkurang saat checkout, tidak boleh minus, total dihitung di server. */
class CheckoutTest extends TestCase
{
    use CreatesLaparinData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
    }

    public function test_checkout_creates_a_pending_order_and_reduces_stock(): void
    {
        $item = $this->menu($this->tenant(), stock: 5);
        $customer = $this->customer();
        $this->addToCart($customer, $item, 3);
        $this->assertStock($item, 5);

        $response = $this->post(route('cart.checkout'), ['checkout_token' => $this->reviewCart()]);

        $order = Order::query()->sole();
        $response->assertRedirect(route('orders.show', ['code' => $order->code]));
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame($customer->id, $order->user_id);
        $this->assertStock($item, 2);
        $this->assertNull(session('laparin.cart'));
    }

    public function test_the_total_is_calculated_by_the_server_and_ignores_client_values(): void
    {
        $tenant = $this->tenant();
        $rice = $this->menu($tenant, price: 22000, name: 'Nasi Ayam');
        $drink = $this->menu($tenant, price: 5000, name: 'Es Teh');
        $customer = $this->customer();
        $this->addToCart($customer, $rice, 2);
        $this->addToCart($customer, $drink, 3);

        $this->post(route('cart.checkout'), [
            'checkout_token' => $this->reviewCart(),
            'total' => 1,
            'price' => 1,
            'quantities' => [$rice->id => 1],
        ]);

        $order = Order::query()->sole();
        $this->assertSame(59000, $order->total);
        $this->assertDatabaseHas('order_items', ['menu_item_id' => $rice->id, 'unit_price' => 22000, 'quantity' => 2]);
        $this->assertDatabaseHas('order_items', ['menu_item_id' => $drink->id, 'unit_price' => 5000, 'quantity' => 3]);
    }

    public function test_the_last_portions_can_be_bought_and_stock_stops_at_zero(): void
    {
        $item = $this->menu($this->tenant(), stock: 2);
        $this->addToCart($this->customer(), $item, 2);
        $this->post(route('cart.checkout'), ['checkout_token' => $this->reviewCart()]);
        $this->assertStock($item, 0);

        $this->flushSession();
        $this->actingAs($this->customer())->post(route('cart.add', $item))->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('orders', 1);
        $this->assertStock($item, 0);
    }

    public function test_a_cart_cannot_ask_for_more_than_the_remaining_stock(): void
    {
        $item = $this->menu($this->tenant(), stock: 2);
        $this->addToCart($this->customer(), $item, 2);

        $this->post(route('cart.add', $item))->assertSessionHasErrors('cart');

        $this->assertSame(2, session('laparin.cart.quantities')[$item->id]);
    }

    public function test_checkout_is_rejected_when_stock_drops_after_the_cart_was_reviewed(): void
    {
        $item = $this->menu($this->tenant(), stock: 5);
        $this->addToCart($this->customer(), $item, 3);
        $token = $this->reviewCart();
        $this->stock($item, 2);

        $this->post(route('cart.checkout'), ['checkout_token' => $token])->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('orders', 0);
        $this->assertStock($item, 2);
    }

    public function test_one_unavailable_menu_cancels_the_whole_checkout(): void
    {
        $tenant = $this->tenant();
        $first = $this->menu($tenant, stock: 5, name: 'Menu Satu');
        $second = $this->menu($tenant, stock: 5, name: 'Menu Dua');
        $customer = $this->customer();
        $this->addToCart($customer, $first, 2);
        $this->addToCart($customer, $second, 2);
        $token = $this->reviewCart();
        $this->stock($second, 1);

        $this->post(route('cart.checkout'), ['checkout_token' => $token])->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertStock($first, 5);
        $this->assertStock($second, 1);
    }

    public function test_checkout_is_rejected_when_the_price_changes_after_review(): void
    {
        $item = $this->menu($this->tenant(), stock: 5, price: 20000);
        $this->addToCart($this->customer(), $item);
        $token = $this->reviewCart();
        $item->update(['price' => 25000]);

        $this->post(route('cart.checkout'), ['checkout_token' => $token])->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('orders', 0);
        $this->assertStock($item, 5);
    }

    public function test_sending_the_same_checkout_twice_creates_only_one_order(): void
    {
        $item = $this->menu($this->tenant(), stock: 5);
        $this->addToCart($this->customer(), $item, 2);
        $token = $this->reviewCart();
        $this->post(route('cart.checkout'), ['checkout_token' => $token]);
        $order = Order::query()->sole();

        $this->post(route('cart.checkout'), ['checkout_token' => $token])
            ->assertRedirect(route('orders.show', ['code' => $order->code]));

        $this->assertDatabaseCount('orders', 1);
        $this->assertStock($item, 3);
    }

    public function test_checkout_requires_the_cart_to_be_reviewed_first(): void
    {
        $item = $this->menu($this->tenant(), stock: 5);
        $this->addToCart($this->customer(), $item);

        $this->post(route('cart.checkout'), ['checkout_token' => session('laparin.cart.token')])
            ->assertRedirect(route('cart.index'))->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('orders', 0);
        $this->assertStock($item, 5);
    }

    public function test_an_empty_cart_cannot_be_checked_out(): void
    {
        $this->actingAs($this->customer())
            ->post(route('cart.checkout'), ['checkout_token' => (string) Str::uuid()])
            ->assertRedirect(route('cart.index'))->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_yesterdays_stock_cannot_be_ordered_today(): void
    {
        $item = $this->menu($this->tenant(), stock: null);
        $this->stock($item, 10, today('Asia/Jakarta')->subDay()->toDateString());

        $this->actingAs($this->customer())->post(route('cart.add', $item))->assertSessionHasErrors('cart');

        $this->assertNull(session('laparin.cart'));
    }

    public function test_one_cart_cannot_mix_menus_from_two_tenants(): void
    {
        $first = $this->menu($this->tenant('Gerai Satu'), name: 'Menu Satu');
        $second = $this->menu($this->tenant('Gerai Dua'), name: 'Menu Dua');
        $this->addToCart($this->customer(), $first);

        $this->post(route('cart.add', $second))->assertSessionHasErrors('cart');

        $this->assertSame([$first->id => 1], session('laparin.cart.quantities'));
    }

    public function test_quantity_outside_one_to_ninety_nine_is_rejected(): void
    {
        $item = $this->menu($this->tenant(), stock: 200);
        $this->addToCart($this->customer(), $item);

        foreach ([0, -1, 100] as $quantity) {
            $this->patch(route('cart.update', ['menu' => $item->id]), ['quantity' => $quantity])
                ->assertSessionHasErrors('quantity');
        }

        $this->assertSame(1, session('laparin.cart.quantities')[$item->id]);
    }

    public function test_only_customers_can_check_out(): void
    {
        $this->post(route('cart.checkout'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
            ->post(route('cart.checkout'), ['checkout_token' => (string) Str::uuid()])
            ->assertForbidden();

        $this->assertDatabaseCount('orders', 0);
    }
}