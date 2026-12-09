<?php

namespace App\Services;

use App\Models\InventoryItem;
use App\Models\InventoryLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class InventoryStockPlanning
{
    private const LEAD_DAYS = 7;
    private const REVIEW_DAYS = 14;
    private const SAFETY_STOCK = 5;

    public function recommend(Collection $items): array
    {
        $end = CarbonImmutable::now('Asia/Manila')->startOfMonth();
        $start = $end->subMonths(3);
        $days = (int) $start->diffInDays($end);
        $months = [$start->format('Y-m'), $start->addMonth()->format('Y-m'), $start->addMonths(2)->format('Y-m')];
        $issues = InventoryLog::query()
            ->where('action', 'deduct')
            ->where('deduction_reason', 'operations')
            ->where('quantity_changed', '<', 0)
            ->where('created_at', '>=', $start->utc())
            ->where('created_at', '<', $end->utc())
            ->get(['inventory_item_id', 'quantity_changed', 'created_at'])
            ->groupBy('inventory_item_id');

        $recommendations = $items->map(function (InventoryItem $item) use ($issues, $months, $days) {
            $byMonth = $issues->get($item->id, collect())
                ->groupBy(fn (InventoryLog $log) => $log->created_at->copy()->setTimezone('Asia/Manila')->format('Y-m'));
            $monthlyUsage = collect($months)->mapWithKeys(fn (string $month) => [
                $month => $byMonth->has($month) ? -$byMonth[$month]->sum('quantity_changed') : null,
            ]);
            $hasUsageHistory = $monthlyUsage->every(fn ($units) => $units !== null);
            $minimum = (int) $item->minimum_stock;
            $stock = max(0, (int) $item->quantity);
            $equipment = $item->isEquipment();
            $replenishmentTarget = $item->replenishmentTarget();
            $average = $point = $target = $order = $cost = null;

            if ($item->status === 'damaged') {
                $action = 'Inspect or repair';
                $reason = 'This item is marked damaged. Verify how many units are usable.';
            } elseif ($item->status === 'inactive') {
                $action = 'Review item status';
                $reason = 'This item is marked inactive.';
            } elseif ($replenishmentTarget !== null) {
                $point = $minimum;
                $target = $replenishmentTarget;
                $order = max(0, $target - $stock);
                $action = $order > 0 ? 'Replenish to maximum' : 'Monitor stock';
                $reason = $order > 0 ? "Stock is below the maximum of {$target}." : "Stock has reached the maximum of {$target}.";
            } elseif ($equipment) {
                $action = $stock <= $minimum ? 'Review equipment availability' : 'Monitor equipment';
                $reason = 'Reusable equipment is reviewed using availability and condition.';
            } elseif (!$hasUsageHistory) {
                $action = match ($item->stockStatus()) {
                    'out_of_stock' => 'Restock now',
                    'low_stock' => 'Refill or purchase stock',
                    default => 'Review stock manually',
                };
                $reason = $item->hasStockShortage()
                    ? 'Stock is below the minimum or unavailable. Check the order quantity manually because usage history is incomplete.'
                    : 'Operations issues are missing for one or more months.';
            } else {
                $average = $monthlyUsage->sum() / $days;
                $point = max($minimum, (int) ceil($average * self::LEAD_DAYS) + self::SAFETY_STOCK);
                $target = max($point + 1, (int) ceil($average * (self::LEAD_DAYS + self::REVIEW_DAYS)) + self::SAFETY_STOCK);
                $order = $stock <= $point ? max(0, $target - $stock) : 0;
                $action = $order > 0 ? 'Reorder' : 'Monitor stock';
                $reason = $order > 0 ? "Stock is at or below the reorder point of {$point}." : "Stock is above the reorder point of {$point}.";
            }
            $cost = $order > 0 && (float) $item->price > 0 ? round($order * (float) $item->price, 2) : null;

            return [
                'item_id' => $item->id,
                'item_name' => $item->item_name,
                'current_quantity' => $stock,
                'category_type' => $item->category,
                'inventory_category' => $item->isEquipment() ? 'equipment' : $item->category_type,
                'unit' => $item->unit,
                'unit_cost' => (float) $item->price > 0 ? (float) $item->price : null,
                'status' => $item->status,
                'stock_status' => $item->stockStatus(),
                'restock_requested_at' => $item->restock_requested_at?->toISOString(),
                'recommended_min' => $minimum,
                'restock_target' => $item->restock_target,
                'replenishment_target' => $replenishmentTarget,
                'low_stock_threshold' => $item->low_stock_threshold,
                'effective_low_stock_threshold' => $item->lowStockThreshold(),
                'monthly_usage' => $monthlyUsage,
                'average_daily_usage' => $average === null ? null : round($average, 2),
                'reorder_point' => $point,
                'target_stock' => $target,
                'suggested_order' => $order,
                'estimated_cost' => $cost,
                'action' => $action,
                'reason' => $reason,
            ];
        });

        return [
            'items' => $recommendations,
            'period_start' => $start->toDateString(),
            'period_end' => $end->subDay()->toDateString(),
            'lead_days' => self::LEAD_DAYS,
            'review_days' => self::REVIEW_DAYS,
            'safety_stock' => self::SAFETY_STOCK,
        ];
    }
}
