<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Http\JsonResponse;

class PerformanceDashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $customers = Customer::query()
            ->with('orders.items.product')
            ->latest('id')
            ->limit(75)
            ->get();

        $leaderboard = [];

        foreach ($customers as $customer) {
            $allOrders = $customer->orders;

            $completedOrders = $customer->orders
                ->where('status', 'completed');

            $orderCount = $allOrders->count();
            $latestOrderDate = optional($customer->orders->sortByDesc('placed_at')->first())->placed_at;

            $totalSpent = 0;
            $itemCount = 0;
            $categorySpend = [];

            foreach ($completedOrders as $order) {
                $totalSpent += (int) $order->total_cents;
                $itemCount += $order->items->count();

                $orderItems = $order->items;

                foreach ($orderItems as $orderItem) {
                    $category = $orderItem->product->category;

                    $categorySpend[$category] = ($categorySpend[$category] ?? 0)
                        + ($orderItem->unit_price_cents * $orderItem->quantity);
                }
            }

            arsort($categorySpend);

            $leaderboard[] = [
                'customer_id' => $customer->id,
                'name' => $customer->name,
                'order_count' => $orderCount,
                'completed_order_count' => $completedOrders->count(),
                'latest_order_date' => $latestOrderDate,
                'item_count' => $itemCount,
                'total_spent_cents' => $totalSpent,
                'favorite_category' => array_key_first($categorySpend),
            ];
        }

        usort($leaderboard, fn (array $a, array $b): int => $b['total_spent_cents'] <=> $a['total_spent_cents']);

        $orders = Order::whereBetween('placed_at', [now()->subDays(13), now()])
            ->where('status', 'completed')
            ->get();

        $revenueByDay = $orders
            ->groupBy(function ($order) {
                return $order->placed_at->format('Y-m-d');
            })
            ->map(function ($ordersForDay) {
                return $ordersForDay->sum('total_cents');
            });

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'leaderboard' => array_slice($leaderboard, 0, 15),
            'revenue_by_day' => $revenueByDay,
        ]);
    }
}
