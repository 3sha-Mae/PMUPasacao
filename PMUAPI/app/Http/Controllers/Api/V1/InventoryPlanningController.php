<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\RevenueForecastSamira;
use App\Models\Transaction;
use App\Http\Resources\InventoryItemResource;
use App\Services\InventoryStockPlanning;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryPlanningController extends Controller
{
    public function index(InventoryStockPlanning $stockPlanning)
    {
        $forecasts = RevenueForecastSamira::orderBy('forecast_date')->get();

        $peakForecasts = $forecasts->filter(fn($f) => $this->isPeakSeason($f->forecast_date));
        $offPeakForecasts = $forecasts->filter(fn($f) => $this->isOffPeakSeason($f->forecast_date));

        $items = InventoryItem::orderBy('item_name')->get();

        $lowStock = fn (InventoryItem $item) => $item->hasStockShortage();
        $byCategoryType = $items->groupBy('category')->map(function ($group) use ($lowStock) {
            return [
                'total_items' => $group->count(),
                'total_quantity' => $group->sum('quantity'),
                'low_stock_count' => $group->filter($lowStock)->count(),
            ];
        });

        $totalPeakRevenue = $peakForecasts->sum('predicted_revenue');
        $totalOffPeakRevenue = $offPeakForecasts->sum('predicted_revenue');

        $inventoryValue = $items->sum(function ($item) {
            return $item->quantity;
        });

        $stockPlan = $stockPlanning->recommend($items);

        return response()->json([
            'peak_season' => [
                'label' => 'January – June',
                'forecast_count' => $peakForecasts->count(),
                'total_revenue' => (float) $totalPeakRevenue,
                'avg_revenue' => $peakForecasts->count() > 0 ? (float) ($totalPeakRevenue / $peakForecasts->count()) : 0,
            ],
            'off_peak_season' => [
                'label' => 'July – December',
                'forecast_count' => $offPeakForecasts->count(),
                'total_revenue' => (float) $totalOffPeakRevenue,
                'avg_revenue' => $offPeakForecasts->count() > 0 ? (float) ($totalOffPeakRevenue / $offPeakForecasts->count()) : 0,
            ],
            'inventory_summary' => [
                'total_items' => $items->count(),
                'total_quantity' => (int) $inventoryValue,
                'by_category_type' => $byCategoryType,
                'low_stock_items' => $items->filter($lowStock)->count(),
            ],
            'recommended_stock' => $stockPlan['items'],
            'stock_planning' => collect($stockPlan)->except('items'),
            'budget_guidance' => $this->generateBudgetGuidance($items, $forecasts),
        ]);
    }

    public function planningView()
    {
        $items = InventoryItem::orderBy('category')->orderBy('item_name')->get();
        $forecasts = RevenueForecastSamira::orderBy('forecast_date')->get();

        $lowStockItems = $items->filter(fn (InventoryItem $item) =>
            in_array($item->stockStatus(), ['low_stock', 'out_of_stock'], true)
        )->values();

        $forecastByMonth = [];
        foreach ($forecasts as $f) {
            $month = $f->forecast_date->format('Y-m');
            $forecastByMonth[$month] ??= [
                'date' => $month,
                'revenue' => 0,
                'season' => $f->season,
            ];
            $forecastByMonth[$month]['revenue'] += (float) $f->predicted_revenue;
        }

        $actualYears = Transaction::query()->completed()
            ->selectRaw('SUBSTR(transaction_date, 1, 4) as transaction_year')
            ->distinct()->pluck('transaction_year')->map(fn ($year) => (int) $year);

        return response()->json([
            'items' => $items,
            'forecasts' => $forecasts,
            'low_stock_items' => InventoryItemResource::collection($lowStockItems)->resolve(),
            'forecast_by_month' => $forecastByMonth,
            'actual_years' => $actualYears,
            'peak_months' => range(1, 6),
            'off_peak_months' => range(7, 12),
        ]);
    }

    private function isPeakSeason($date): bool
    {
        $month = (int) $date->format('n');

        return $month >= 1 && $month <= 6;
    }

    private function isOffPeakSeason($date): bool
    {
        $month = (int) $date->format('n');

        return $month >= 7 && $month <= 12;
    }

    private function generateBudgetGuidance($items, $forecasts): array
    {
        $peakRevenue = $forecasts->filter(fn($f) => $this->isPeakSeason($f->forecast_date))->sum('predicted_revenue');
        $offPeakRevenue = $forecasts->filter(fn($f) => $this->isOffPeakSeason($f->forecast_date))->sum('predicted_revenue');

        $equipmentTotal = $items->where('category', 'Equipment')->sum('quantity');
        $materialsTotal = $items->where('category', 'Materials')->sum('quantity');
        $suppliesTotal = $items->where('category', 'Office Supplies')->sum('quantity');

        return [
            'peak_budget_allocation' => [
                'equipment' => (int) ($peakRevenue * 0.4),
                'materials' => (int) ($peakRevenue * 0.35),
                'supplies' => (int) ($peakRevenue * 0.25),
            ],
            'off_peak_budget_allocation' => [
                'equipment' => (int) ($offPeakRevenue * 0.3),
                'materials' => (int) ($offPeakRevenue * 0.4),
                'supplies' => (int) ($offPeakRevenue * 0.3),
            ],
            'current_stock_levels' => [
                'equipment' => (int) $equipmentTotal,
                'materials' => (int) $materialsTotal,
                'supplies' => (int) $suppliesTotal,
            ],
            'peak_revenue' => (float) $peakRevenue,
            'off_peak_revenue' => (float) $offPeakRevenue,
        ];
    }

    public function requestRestock(Request $request, InventoryItem $item)
    {
        return DB::transaction(function () use ($request, $item) {
            $item = InventoryItem::query()->lockForUpdate()->findOrFail($item->id);
            if (!$item->hasStockShortage()) {
                throw ValidationException::withMessages(['item' => 'This item no longer has a stock shortage.']);
            }

            if ($item->restock_requested_at === null) {
                $item->restock_requested_at = now();
                $item->restock_requested_by = $request->user()->id;
                $item->save();
            }

            return response()->json([
                'item_id' => $item->id,
                'restock_requested_at' => $item->restock_requested_at->toISOString(),
            ]);
        });
    }

    public function allocations(Request $request)
    {
        $data = $request->validate(['month' => 'required|date_format:Y-m']);
        $entries = DB::table('inventory_allocations')
            ->where('month_start', $data['month'].'-01')
            ->get(['inventory_item_id', 'action', 'urgent', 'quantity', 'incoming_quantity', 'unit_cost', 'reason'])
            ->map(fn ($entry) => [
                'item_id' => (int) $entry->inventory_item_id,
                'action' => $entry->action,
                'urgent' => (bool) $entry->urgent,
                'quantity' => $entry->quantity === null ? null : (int) $entry->quantity,
                'incoming_quantity' => (int) $entry->incoming_quantity,
                'unit_cost' => $entry->unit_cost === null ? null : (float) $entry->unit_cost,
                'reason' => $entry->reason,
            ]);

        return response()->json($entries);
    }

    public function saveAllocation(Request $request, InventoryItem $item)
    {
        $data = $request->validate([
            'month' => 'required|date_format:Y-m',
            ...$this->allocationRules(),
        ]);
        $this->persistAllocations($data['month'], [$data + ['item_id' => $item->id]], false, $request->user()->hasRole('Port Manager'));

        return response()->noContent();
    }

    public function saveAllocations(Request $request)
    {
        $rules = [
            'month' => 'required|date_format:Y-m',
            'entries' => 'required|array|list|min:1',
            'entries.*' => 'required|array:item_id,action,urgent,quantity,incoming_quantity,unit_cost,reason',
            'entries.*.item_id' => 'required|integer|min:1|distinct',
        ];
        foreach ($this->allocationRules() as $field => $rule) {
            $rules['entries.*.'.$field] = $rule;
        }

        $data = $request->validate($rules);
        $this->persistAllocations($data['month'], $data['entries'], true, $request->user()->hasRole('Port Manager'));

        return response()->noContent();
    }

    private function allocationRules(): array
    {
        return [
            'action' => 'required|in:restock,purchase,replace,repair',
            'urgent' => 'required|boolean',
            'quantity' => 'present|nullable|integer|min:0|max:1000000',
            'incoming_quantity' => 'required|integer|min:0|max:1000000',
            'unit_cost' => 'sometimes|nullable|numeric|min:0|max:9999999999.99|decimal:0,2',
            'reason' => 'nullable|string|max:255',
        ];
    }

    private function persistAllocations(string $month, array $entries, bool $bulk, bool $canEditPrices): void
    {
        DB::transaction(function () use ($month, $entries, $bulk, $canEditPrices) {
            $items = InventoryItem::query()->whereIntegerInRaw('id', array_column($entries, 'item_id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $savedCosts = DB::table('inventory_allocations')->where('month_start', $month.'-01')
                ->whereIntegerInRaw('inventory_item_id', $items->keys()->all())
                ->pluck('unit_cost', 'inventory_item_id');
            $now = now();
            $rows = [];

            foreach ($entries as $index => $entry) {
                $field = $bulk ? "entries.{$index}." : '';
                $item = $items->get($entry['item_id']);
                if (!$item) {
                    throw ValidationException::withMessages([$field.'item_id' => 'This inventory item is no longer available.']);
                }
                $isRestock = $entry['action'] === 'restock';
                $actionAllowed = $item->isEquipment() ? !$isRestock : $isRestock;
                if (!$actionAllowed) {
                    throw ValidationException::withMessages([
                        $field.'action' => "Choose an allocation action that applies to {$item->item_name}.",
                    ]);
                }

                $savedCost = $savedCosts->get($item->id);
                $cost = array_key_exists('unit_cost', $entry) ? $entry['unit_cost'] : $savedCost;
                abort_if(!$canEditPrices && ($cost === null ? $savedCost !== null : $savedCost === null || (float) $cost !== (float) $savedCost),
                    403, 'Only the Port Manager can change inventory prices.');

                $rows[] = [
                    'month_start' => $month.'-01',
                    'inventory_item_id' => $item->id,
                    'action' => $entry['action'],
                    'urgent' => $entry['urgent'],
                    'quantity' => $entry['quantity'],
                    'incoming_quantity' => $entry['action'] === 'repair' ? 0 : $entry['incoming_quantity'],
                    'unit_cost' => $cost,
                    'reason' => $entry['reason'] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 75) as $batch) {
                DB::table('inventory_allocations')->upsert($batch, ['month_start', 'inventory_item_id'],
                    ['action', 'urgent', 'quantity', 'incoming_quantity', 'unit_cost', 'reason', 'updated_at']);
            }
        });
    }

    public function updateMinimumStock(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|integer|min:0',
            'minimum_stock' => 'required|integer|min:0',
            'restock_target' => 'nullable|integer|min:1|max:1000000',
            'low_stock_threshold' => 'nullable|integer|min:0|max:1000000',
        ]);

        $item = DB::transaction(function () use ($data) {
            $item = InventoryItem::query()->lockForUpdate()->findOrFail($data['id']);
            $item->minimum_stock = $data['minimum_stock'];
            $item->fill(array_intersect_key($data, array_flip(['restock_target', 'low_stock_threshold'])));
            $item->save();

            return $item;
        });

        return response()->json([
            'message' => 'Minimum stock updated successfully',
            'item' => [
                'id' => $item->id,
                'item_name' => $item->item_name,
                'minimum_stock' => $item->minimum_stock,
                'restock_target' => $item->restock_target,
                'low_stock_threshold' => $item->low_stock_threshold,
            ],
        ]);
    }
}
