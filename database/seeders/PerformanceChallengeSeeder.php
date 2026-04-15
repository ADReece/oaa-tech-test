<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\Seeder;

class PerformanceChallengeSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $products = Product::factory()->count(120)->create();

        Customer::factory()->count(180)->create()->each(function (Customer $customer) use ($products): void {
            $orders = Order::factory()
                ->count(random_int(8, 16))
                ->for($customer)
                ->create();

            foreach ($orders as $order) {
                $itemsToCreate = random_int(2, 6);
                $items = collect();

                for ($i = 0; $i < $itemsToCreate; $i++) {
                    $product = $products->random();
                    $quantity = random_int(1, 4);

                    $items->push(OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'quantity' => $quantity,
                        'unit_price_cents' => $product->price_cents,
                    ]));
                }

                $totalCents = $items->sum(function (OrderItem $item): int {
                    return $item->unit_price_cents * $item->quantity;
                });

                $order->update([
                    'total_cents' => $totalCents,
                ]);
            }
        });
    }
}
