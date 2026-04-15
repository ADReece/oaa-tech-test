<?php

namespace Tests\Performance;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OptimisationGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedDataset();
    }

    public function test_dashboard_endpoint_stays_within_query_budget(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->getJson('/challenge/dashboard');

        DB::disableQueryLog();
        $queryCount = count(DB::getQueryLog());

        $response->assertOk();
        $response->assertJsonStructure([
            'generated_at',
            'leaderboard',
            'revenue_by_day',
        ]);

        $this->assertLessThanOrEqual(
            35,
            $queryCount,
            "Query budget exceeded. Expected <= 35 queries, got {$queryCount}. Reduce N+1 queries and repeated aggregate scans."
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
}
