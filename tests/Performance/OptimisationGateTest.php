<?php

namespace Tests\Performance;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OptimisationGateTest extends TestCase
{
    use RefreshDatabase;

    private const QUERY_BUDGET = 35;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedDataset();
    }

    public function test_dashboard_endpoint_stays_within_query_budget(): void
    {
        $startedAt = microtime(true);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->getJson('/challenge/dashboard');

        DB::disableQueryLog();
        $queryCount = count(DB::getQueryLog());
        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        $this->writeMetrics([
            'query_count' => $queryCount,
            'query_budget' => self::QUERY_BUDGET,
            'duration_ms' => $durationMs,
            'status' => $queryCount <= self::QUERY_BUDGET ? 'pass' : 'fail',
        ]);

        $response->assertOk();
        $response->assertJsonStructure([
            'generated_at',
            'leaderboard',
            'revenue_by_day',
        ]);

        $this->assertLessThanOrEqual(
            self::QUERY_BUDGET,
            $queryCount,
            "Query budget exceeded. Expected <= ".self::QUERY_BUDGET." queries, got {$queryCount}. Reduce N+1 queries and repeated aggregate scans."
        );
    }

    public function test_dashboard_endpoint_does_not_use_lazy_loading(): void
    {
        Model::preventLazyLoading();

        try {
            $this->getJson('/challenge/dashboard')->assertOk();
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    public function test_dashboard_endpoint_returns_expected_data(): void
    {
        $response = $this->getJson('/challenge/dashboard')->assertOk();

        $payload = $response->json();
        $leaderboard = $payload['leaderboard'] ?? [];
        $revenueByDay = $payload['revenue_by_day'] ?? [];

        $expectedLeaderboard = $this->expectedLeaderboard();
        $expectedRevenueByDay = $this->expectedRevenueByDay();

        $this->assertNotEmpty($leaderboard, 'Leaderboard should not be empty.');
        $this->assertSame(
            array_column($expectedLeaderboard, 'customer_id'),
            array_column($leaderboard, 'customer_id'),
            'Leaderboard ranking is incorrect or data is missing.'
        );

        $expectedByCustomerId = collect($expectedLeaderboard)->keyBy('customer_id');

        foreach ($leaderboard as $row) {
            $expected = $expectedByCustomerId->get($row['customer_id']);

            $this->assertNotNull($expected, "Unexpected customer_id {$row['customer_id']} returned in leaderboard.");
            $this->assertSame($expected['name'], $row['name']);
            $this->assertSame($expected['order_count'], $row['order_count']);
            $this->assertSame($expected['completed_order_count'], $row['completed_order_count']);
            $this->assertSame($expected['item_count'], $row['item_count']);
            $this->assertSame($expected['total_spent_cents'], $row['total_spent_cents']);
            $this->assertSame($expected['favorite_category'], $row['favorite_category']);

            $expectedTimestamp = $expected['latest_order_date'] ? Carbon::parse($expected['latest_order_date'])->timestamp : null;
            $actualTimestamp = $row['latest_order_date'] ? Carbon::parse($row['latest_order_date'])->timestamp : null;

            $this->assertSame($expectedTimestamp, $actualTimestamp, 'Latest order date does not match expected value.');
        }

        ksort($revenueByDay);
        ksort($expectedRevenueByDay);

        $this->assertSame($expectedRevenueByDay, $revenueByDay, 'Revenue by day data is incorrect.');
    }

    private function seedDataset(): void
    {
        $products = Product::factory()->count(40)->create();

        Customer::factory()->count(30)->create()->each(function (Customer $customer) use ($products): void {
            $orders = Order::factory()
                ->count(8)
                ->for($customer)
                ->create();

            foreach ($orders as $order) {
                $items = collect();

                foreach (range(1, 4) as $_) {
                    $product = $products->random();
                    $quantity = random_int(1, 3);

                    $items->push(OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'quantity' => $quantity,
                        'unit_price_cents' => $product->price_cents,
                    ]));
                }

                $order->update([
                    'total_cents' => $items->sum(fn (OrderItem $item): int => $item->unit_price_cents * $item->quantity),
                    'status' => 'completed',
                ]);
            }
        });
    }

    private function writeMetrics(array $metrics): void
    {
        $directory = base_path('build');

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents(
            $directory.'/performance-metrics.json',
            json_encode($metrics, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function expectedLeaderboard(): array
    {
        $customers = Customer::query()
            ->with('orders.items.product')
            ->latest('id')
            ->limit(75)
            ->get();

        $leaderboard = [];

        foreach ($customers as $customer) {
            $allOrders = $customer->orders;
            $completedOrders = $customer->orders->where('status', 'completed');
            $categorySpend = [];
            $itemCount = 0;
            $totalSpent = 0;

            foreach ($completedOrders as $order) {
                $totalSpent += (int) $order->total_cents;
                $itemCount += $order->items->count();

                foreach ($order->items as $orderItem) {
                    $category = $orderItem->product->category;

                    $categorySpend[$category] = ($categorySpend[$category] ?? 0)
                        + ($orderItem->unit_price_cents * $orderItem->quantity);
                }
            }

            arsort($categorySpend);

            $leaderboard[] = [
                'customer_id' => $customer->id,
                'name' => $customer->name,
                'order_count' => $allOrders->count(),
                'completed_order_count' => $completedOrders->count(),
                'latest_order_date' => optional($customer->orders->sortByDesc('placed_at')->first())->placed_at,
                'item_count' => $itemCount,
                'total_spent_cents' => $totalSpent,
                'favorite_category' => array_key_first($categorySpend),
            ];
        }

        usort($leaderboard, fn (array $a, array $b): int => $b['total_spent_cents'] <=> $a['total_spent_cents']);

        return array_slice($leaderboard, 0, 15);
    }

    /**
     * @return array<string, int>
     */
    private function expectedRevenueByDay(): array
    {
        return Order::query()
            ->whereBetween('placed_at', [now()->subDays(13), now()])
            ->where('status', 'completed')
            ->get()
            ->groupBy(function (Order $order): string {
                return $order->placed_at->format('Y-m-d');
            })
            ->map(function ($ordersForDay): int {
                return (int) $ordersForDay->sum('total_cents');
            })
            ->all();
    }
}
