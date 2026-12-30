<?php

namespace Code20\Cart\Services;

use Illuminate\Support\Facades\DB;
use Code20\Cart\Models\Cart;
use Code20\Cart\Models\CartItem;

/**
 * Reporting service for cart and purchase analytics.
 *
 * Provides:
 * - Items bought (from converted carts)
 * - Price change tracking (comparing cart item snapshots to current prices)
 * - Cart abandonment stats
 * - Revenue by product
 */
class ReportService
{
    /**
     * Get items that were bought (carts with status "converted").
     *
     * @param array $filters  Optional: ['from' => date, 'to' => date, 'product_id' => string]
     */
    public function itemsBought(array $filters = []): array
    {
        $query = CartItem::query()
            ->whereHas('cart', function ($q) use ($filters) {
                $q->where('status', 'converted');

                if (isset($filters['from'])) {
                    $q->where('created_at', '>=', $filters['from']);
                }

                if (isset($filters['to'])) {
                    $q->where('created_at', '<=', $filters['to']);
                }
            });

        if (isset($filters['product_id'])) {
            $query->where('product_id', $filters['product_id']);
        }

        return $query->get()
            ->groupBy('product_id')
            ->map(function ($items, $productId) {
                $first = $items->first();

                return [
                    'product_id' => $productId,
                    'product_name' => $first->product_name,
                    'total_quantity' => $items->sum('quantity'),
                    'total_revenue' => round($items->sum(fn ($i) => $i->line_total), 2),
                    'average_unit_price' => round($items->avg('unit_price'), 2),
                    'times_purchased' => $items->count(),
                ];
            })
            ->values()
            ->toArray();
    }

    /**
     * Track price changes for products that have been in carts.
     *
     * Compares the snapshotted unit_price in cart_items against the
     * current product price (if you provide a price resolver callback).
     *
     * @param callable $currentPriceResolver  fn(string $productId): ?float
     * @param array    $filters               Optional: ['from' => date, 'to' => date]
     */
    public function priceChanges(callable $currentPriceResolver, array $filters = []): array
    {
        $query = CartItem::query();

        if (isset($filters['from'])) {
            $query->where('created_at', '>=', $filters['from']);
        }

        if (isset($filters['to'])) {
            $query->where('created_at', '<=', $filters['to']);
        }

        $items = $query->get();

        $changes = [];

        foreach ($items as $item) {
            $currentPrice = $currentPriceResolver($item->product_id);

            if ($currentPrice === null) {
                continue;
            }

            $snapshotPrice = (float) $item->unit_price;

            if (abs($currentPrice - $snapshotPrice) > 0.001) {
                $changes[] = [
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name,
                    'snapshot_price' => $snapshotPrice,
                    'current_price' => $currentPrice,
                    'difference' => round($currentPrice - $snapshotPrice, 2),
                    'percentage_change' => $snapshotPrice > 0
                        ? round((($currentPrice - $snapshotPrice) / $snapshotPrice) * 100, 2)
                        : null,
                    'cart_id' => $item->cart_id,
                    'recorded_at' => $item->created_at?->toIso8601String(),
                ];
            }
        }

        return $changes;
    }

    /**
     * Cart abandonment statistics.
     */
    public function abandonmentStats(array $filters = []): array
    {
        $query = Cart::query();

        if (isset($filters['from'])) {
            $query->where('created_at', '>=', $filters['from']);
        }

        if (isset($filters['to'])) {
            $query->where('created_at', '<=', $filters['to']);
        }

        $total = (clone $query)->count();
        $converted = (clone $query)->where('status', 'converted')->count();
        $abandoned = (clone $query)->where('status', 'abandoned')->count();
        $active = (clone $query)->where('status', 'active')->count();

        $abandonedValue = (clone $query)
            ->where('status', 'abandoned')
            ->with('items')
            ->get()
            ->sum(fn (Cart $cart) => $cart->subtotal);

        return [
            'total_carts' => $total,
            'converted' => $converted,
            'abandoned' => $abandoned,
            'active' => $active,
            'conversion_rate' => $total > 0 ? round(($converted / $total) * 100, 2) : 0,
            'abandonment_rate' => $total > 0 ? round((($abandoned + $active) / $total) * 100, 2) : 0,
            'abandoned_value' => round($abandonedValue, 2),
        ];
    }

    /**
     * Revenue by product across all converted carts.
     */
    public function revenueByProduct(array $filters = []): array
    {
        $query = CartItem::query()
            ->whereHas('cart', function ($q) use ($filters) {
                $q->where('status', 'converted');

                if (isset($filters['from'])) {
                    $q->where('created_at', '>=', $filters['from']);
                }

                if (isset($filters['to'])) {
                    $q->where('created_at', '<=', $filters['to']);
                }
            });

        return $query->get()
            ->groupBy('product_id')
            ->map(function ($items, $productId) {
                return [
                    'product_id' => $productId,
                    'product_name' => $items->first()->product_name,
                    'units_sold' => $items->sum('quantity'),
                    'revenue' => round($items->sum(fn ($i) => $i->line_total), 2),
                ];
            })
            ->sortByDesc('revenue')
            ->values()
            ->toArray();
    }

    /**
     * Mark a cart as converted (called by your checkout/payment service).
     */
    public function markAsConverted(int $cartId): void
    {
        Cart::where('id', $cartId)->update(['status' => 'converted']);
    }

    /**
     * Mark stale carts as abandoned.
     *
     * @param int $olderThanDays  Carts inactive for more than this many days
     */
    public function markAbandoned(int $olderThanDays = 7): int
    {
        return Cart::where('status', 'active')
            ->where('updated_at', '<', now()->subDays($olderThanDays))
            ->update(['status' => 'abandoned']);
    }
}