<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OrderStatusTest extends TestCase
{
    private const ALLOWED = [
        'PENDING' => ['DIPROSES', 'DIBATALKAN'],
        'DIPROSES' => ['SIAP'],
        'SIAP' => ['SELESAI'],
        'SELESAI' => [],
        'DIBATALKAN' => [],
    ];

    #[DataProvider('statuses')]
    public function test_each_status_only_allows_the_documented_next_statuses(OrderStatus $status): void
    {
        $next = array_map(fn (OrderStatus $option): string => $option->value, $status->next());

        $this->assertEqualsCanonicalizing(self::ALLOWED[$status->value], $next);
    }

    public static function statuses(): array
    {
        $cases = [];

        foreach (OrderStatus::cases() as $status) {
            $cases[$status->value] = [$status];
        }

        return $cases;
    }
}