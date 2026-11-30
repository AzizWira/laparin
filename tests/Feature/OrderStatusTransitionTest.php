<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLaparinData;
use Tests\TestCase;

class OrderStatusTransitionTest extends TestCase
{
    use CreatesLaparinData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
    }

    public function test_tenant_can_move_an_order_through_the_whole_flow(): void
    {
        $tenant = $this->tenant();
        $order = $this->order($tenant);
        $this->actingAs($this->tenantAccount($tenant));

        foreach ([OrderStatus::Diproses, OrderStatus::Siap, OrderStatus::Selesai] as $next) {
            $this->changeStatus($order, $next->value)
                ->assertRedirect(route('tenant.orders.show', ['code' => $order->code]))
                ->assertSessionHas('status');

            $this->assertSame($next, $order->refresh()->status);
        }
    }

    #[DataProvider('forbiddenTransitions')]
    public function test_server_rejects_a_forbidden_status_change(OrderStatus $from, OrderStatus $to): void
    {
        $tenant = $this->tenant();
        $order = $this->order($tenant, $from);

        $this->actingAs($this->tenantAccount($tenant));
        $this->changeStatus($order, $to->value)->assertSessionHasErrors('status');

        $this->assertSame($from, $order->refresh()->status);
    }

    public static function forbiddenTransitions(): array
    {
        $pairs = [
            ['PENDING', 'PENDING'], ['PENDING', 'SIAP'], ['PENDING', 'SELESAI'],
            ['DIPROSES', 'PENDING'], ['DIPROSES', 'DIPROSES'], ['DIPROSES', 'SELESAI'], ['DIPROSES', 'DIBATALKAN'],
            ['SIAP', 'PENDING'], ['SIAP', 'DIPROSES'], ['SIAP', 'SIAP'], ['SIAP', 'DIBATALKAN'],
            ['SELESAI', 'PENDING'], ['SELESAI', 'DIPROSES'], ['SELESAI', 'SIAP'], ['SELESAI', 'SELESAI'], ['SELESAI', 'DIBATALKAN'],
            ['DIBATALKAN', 'PENDING'], ['DIBATALKAN', 'DIPROSES'], ['DIBATALKAN', 'SIAP'], ['DIBATALKAN', 'SELESAI'], ['DIBATALKAN', 'DIBATALKAN'],
        ];
        $cases = [];

        foreach ($pairs as [$from, $to]) {
            $cases["$from ke $to"] = [OrderStatus::from($from), OrderStatus::from($to)];
        }

        return $cases;
    }

    public function test_an_unknown_status_value_is_rejected(): void
    {
        $tenant = $this->tenant();
        $order = $this->order($tenant);

        $this->actingAs($this->tenantAccount($tenant));
        $this->changeStatus($order, 'DIKIRIM')->assertSessionHasErrors('status');

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
    }

    public function test_cancelling_a_pending_order_returns_the_stock_only_once(): void
    {
        $tenant = $this->tenant();
        $item = $this->menu($tenant, stock: 2);
        $order = $this->order($tenant, item: $item, quantity: 3);
        $this->actingAs($this->tenantAccount($tenant));

        $this->changeStatus($order, 'DIBATALKAN')->assertSessionHas('status');
        $this->assertStock($item, 5);

        $this->changeStatus($order, 'DIBATALKAN')->assertSessionHasErrors('status');
        $this->assertStock($item, 5);
    }

    public function test_cancelling_restores_stock_on_the_order_date_not_on_a_later_day(): void
    {
        $tenant = $this->tenant();
        $item = $this->menu($tenant, stock: 4);
        $order = $this->order($tenant, item: $item, quantity: 1);
        $orderDate = $order->stock_date;

        $this->travel(1)->days();
        $this->stock($item, 20);

        $this->actingAs($this->tenantAccount($tenant));
        $this->changeStatus($order, 'DIBATALKAN')->assertSessionHas('status');

        $this->assertStock($item, 5, $orderDate);
        $this->assertStock($item, 20);
    }

    public function test_another_tenant_cannot_change_the_order(): void
    {
        $order = $this->order($this->tenant('Gerai Satu'));

        $this->actingAs($this->tenantAccount($this->tenant('Gerai Dua')));
        $this->changeStatus($order, 'DIPROSES')->assertNotFound();

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
    }

    public function test_a_customer_cannot_change_an_order_status(): void
    {
        $order = $this->order($this->tenant());

        $this->actingAs($order->customer);
        $this->changeStatus($order, 'DIPROSES')->assertForbidden();

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
    }

    private function changeStatus(Order $order, string $status)
    {
        return $this->patch(route('tenant.orders.update', ['code' => $order->code]), ['status' => $status]);
    }

    private function order(
        Tenant $tenant,
        OrderStatus $status = OrderStatus::Pending,
        ?MenuItem $item = null,
        int $quantity = 1,
    ): Order {
        $item ??= $this->menu($tenant);
        $order = $this->customer()->orders()->create([
            'tenant_id' => $tenant->id,
            'code' => (string) Str::ulid(),
            'checkout_token' => (string) Str::uuid(),
            'stock_date' => MenuItem::stockDate(),
            'status' => $status,
            'total' => $item->price * $quantity,
        ]);
        $order->items()->create([
            'menu_item_id' => $item->id,
            'name' => $item->name,
            'unit_price' => $item->price,
            'quantity' => $quantity,
        ]);

        return $order;
    }
}