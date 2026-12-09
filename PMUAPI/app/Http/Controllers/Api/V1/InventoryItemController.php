<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\InventoryItemResource;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryItemController extends Controller
{
    use LogsAudit;

    public function index()
    {
        $query = InventoryItem::query();

        if ($category = request('category')) {
            $query->where('category', $category);
        }

        if ($name = request('name')) {
            $query->where('item_name', 'like', '%' . $name . '%');
        }

        if ($status = request('status')) {
            $query->withStockStatus($status);
        }

        if (request()->has('page')) {
            return InventoryItemResource::collection($query->paginate(request('per_page', 10)));
        }

        return InventoryItemResource::collection($query->get());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'item_name' => 'required|string',
            'category' => 'required|string',
            'category_type' => 'required|in:equipment,materials,supplies',
            'quantity' => 'nullable|integer|min:0',
            'unit' => 'nullable|string',
            'status' => 'nullable|in:available,inactive,damaged,low_stock,out_of_stock',
            'minimum_stock' => 'nullable|integer|min:0',
            'restock_target' => 'nullable|integer|min:1|max:1000000',
            'low_stock_threshold' => 'nullable|integer|min:0|max:1000000',
            'reorder_quantity' => 'nullable|integer|min:0',
            'average_daily_usage' => 'nullable|numeric|min:0',
        ]);

        $data['minimum_stock'] = $this->calculateMinStock($data);

        $item = InventoryItem::create($data);

        $this->logAudit('create', 'inventory_items', $item->id, null, $this->modelToArray($item, ['item_name', 'category', 'category_type', 'quantity', 'unit', 'status', 'minimum_stock', 'restock_target', 'low_stock_threshold', 'reorder_quantity', 'average_daily_usage']));

        return new InventoryItemResource($item);
    }

    public function show(InventoryItem $item)
    {
        return new InventoryItemResource($item);
    }

    public function update(Request $request, InventoryItem $item)
    {
        $data = $request->validate([
            'item_name' => 'sometimes|required|string',
            'category' => 'sometimes|required|string',
            'category_type' => 'sometimes|required|in:equipment,materials,supplies',
            'quantity' => 'nullable|integer|min:0',
            'unit' => 'nullable|string',
            'status' => 'nullable|in:available,inactive,damaged,low_stock,out_of_stock',
            'minimum_stock' => 'nullable|integer|min:0',
            'restock_target' => 'nullable|integer|min:1|max:1000000',
            'low_stock_threshold' => 'nullable|integer|min:0|max:1000000',
            'reorder_quantity' => 'nullable|integer|min:0',
            'average_daily_usage' => 'nullable|numeric|min:0',
        ]);

        return DB::transaction(function () use ($item, $data) {
            $item = InventoryItem::query()->lockForUpdate()->findOrFail($item->id);
            $data['minimum_stock'] = $this->calculateMinStock($data, $item);
            $fields = ['item_name', 'category', 'category_type', 'quantity', 'unit', 'status', 'minimum_stock', 'restock_target', 'low_stock_threshold', 'reorder_quantity', 'average_daily_usage'];
            $oldValues = $this->modelToArray($item, $fields);
            $item->update($data);
            $this->logAudit('update', 'inventory_items', $item->id, $oldValues, $this->modelToArray($item, $fields));

            return new InventoryItemResource($item);
        });
    }

    public function destroy(InventoryItem $item)
    {
        $this->logAudit('delete', 'inventory_items', $item->id, $this->modelToArray($item, ['item_name', 'category', 'category_type', 'quantity', 'unit', 'status', 'minimum_stock', 'reorder_quantity', 'average_daily_usage']), null);

        $item->delete();

        return response()->noContent();
    }

    private function calculateMinStock(array $data, ?InventoryItem $existing = null): int
    {
        if (isset($data['minimum_stock'])) {
            return (int) $data['minimum_stock'];
        }
        if ($existing && !isset($data['average_daily_usage'])) {
            return (int) $existing->minimum_stock;
        }

        $leadTimeDays = 7;
        $safetyStock = 5;

        $averageDailyUsage = $data['average_daily_usage'] ?? ($existing ? $existing->average_daily_usage : 0);

        if (!is_numeric($averageDailyUsage) || $averageDailyUsage <= 0) {
            return $existing ? (int) $existing->minimum_stock : 0;
        }

        return (int) ceil($averageDailyUsage * $leadTimeDays) + $safetyStock;
    }

    public function logs(InventoryItem $item)
    {
        return response()->json(
            $item->logs()->with('user')->latest()->get()
        );
    }

    public function allLogs()
    {
        return response()->json(
            InventoryLog::with(['item', 'user'])->latest()->get()
        );
    }

    public function addStock(Request $request, InventoryItem $item)
    {
        $data = $request->validate([
            'quantity' => 'required|integer|min:1',
            'note' => 'nullable|string',
            'minimum_stock' => 'nullable|integer|min:0',
        ]);

        return DB::transaction(function () use ($item, $data) {
            $item = InventoryItem::query()->lockForUpdate()->findOrFail($item->id);
            $item->update([
                'quantity' => $item->quantity + $data['quantity'],
                'status' => in_array($item->status, ['inactive', 'damaged'], true) ? $item->status : 'available',
                'minimum_stock' => $data['minimum_stock'] ?? $item->minimum_stock,
            ]);
            InventoryLog::create([
                'inventory_item_id' => $item->id,
                'action' => 'add',
                'quantity_changed' => $data['quantity'],
                'user_id' => Auth::id(),
            ]);

            return new InventoryItemResource($item);
        });
    }

    public function deductStock(Request $request, InventoryItem $item)
    {
        $data = $request->validate([
            'quantity' => 'required|integer|min:1',
            'note' => 'nullable|string',
            'minimum_stock' => 'nullable|integer|min:0',
            'deduction_reason' => 'nullable|in:operations,damage,adjustment',
        ]);

        return DB::transaction(function () use ($item, $data) {
            $item = InventoryItem::query()->lockForUpdate()->findOrFail($item->id);
            if ($data['quantity'] > $item->quantity) {
                throw ValidationException::withMessages(['quantity' => 'Quantity exceeds the stock on hand.']);
            }
            $quantity = $item->quantity - $data['quantity'];
            $item->update([
                'quantity' => $quantity,
                'status' => $quantity === 0 && !in_array($item->status, ['inactive', 'damaged'], true)
                    ? 'out_of_stock'
                    : $item->status,
                'minimum_stock' => $data['minimum_stock'] ?? $item->minimum_stock,
            ]);
            InventoryLog::create([
                'inventory_item_id' => $item->id,
                'action' => 'deduct',
                'quantity_changed' => -$data['quantity'],
                'deduction_reason' => $data['deduction_reason'] ?? null,
                'user_id' => Auth::id(),
            ]);

            return new InventoryItemResource($item);
        });
    }

    public function getPrice(InventoryItem $item)
    {
        return response()->json([
            'id' => $item->id,
            'item_name' => $item->item_name,
            'price' => (float) $item->price,
        ]);
    }

    public function updatePrice(Request $request, InventoryItem $item)
    {
        abort_unless($request->user()->hasRole('Port Manager'), 403);

        $data = $request->validate([
            'price' => 'required|numeric|decimal:0,2|between:0,9999999999.99',
        ]);

        $item = DB::transaction(function () use ($item, $data) {
            $lockedItem = InventoryItem::query()->lockForUpdate()->findOrFail($item->id);
            $oldPrice = $lockedItem->price;
            $lockedItem->update(['price' => $data['price']]);
            $this->logAudit('update', 'inventory_items', $lockedItem->id, ['price' => $oldPrice], ['price' => $lockedItem->price]);

            return $lockedItem;
        });

        return new InventoryItemResource($item);
    }
}
