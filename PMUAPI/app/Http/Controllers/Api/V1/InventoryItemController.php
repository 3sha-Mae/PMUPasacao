<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\InventoryItemResource;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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
            $query->where('status', $status);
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
            'reorder_quantity' => 'nullable|integer|min:0',
            'average_daily_usage' => 'nullable|numeric|min:0',
        ]);

        $data['minimum_stock'] = $this->calculateMinStock($data);

        $item = InventoryItem::create($data);

        $this->logAudit('create', 'inventory_items', $item->id, null, $this->modelToArray($item, ['item_name', 'category', 'category_type', 'quantity', 'unit', 'status', 'minimum_stock', 'reorder_quantity', 'average_daily_usage']));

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
            'reorder_quantity' => 'nullable|integer|min:0',
            'average_daily_usage' => 'nullable|numeric|min:0',
        ]);

        $data['minimum_stock'] = $this->calculateMinStock($data, $item);

        $oldValues = $this->modelToArray($item, ['item_name', 'category', 'category_type', 'quantity', 'unit', 'status', 'minimum_stock', 'reorder_quantity', 'average_daily_usage']);

        $item->update($data);

        $this->logAudit('update', 'inventory_items', $item->id, $oldValues, $this->modelToArray($item, ['item_name', 'category', 'category_type', 'quantity', 'unit', 'status', 'minimum_stock', 'reorder_quantity', 'average_daily_usage']));

        return new InventoryItemResource($item);
    }

    public function destroy(InventoryItem $item)
    {
        $this->logAudit('delete', 'inventory_items', $item->id, $this->modelToArray($item, ['item_name', 'category', 'category_type', 'quantity', 'unit', 'status', 'minimum_stock', 'reorder_quantity', 'average_daily_usage']), null);

        $item->delete();

        return response()->noContent();
    }

    private function calculateMinStock(array $data, ?InventoryItem $existing = null): int
    {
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

        $item->increment('quantity', $data['quantity']);
        $item->update(['status' => $item->quantity > 0 ? 'available' : $item->status]);

        if (isset($data['minimum_stock'])) {
            $item->update(['minimum_stock' => $data['minimum_stock']]);
        } else {
            $item->update(['minimum_stock' => $this->calculateMinStock([
                'average_daily_usage' => $item->average_daily_usage,
                'minimum_stock' => $item->minimum_stock,
            ], $item)]);
        }

        InventoryLog::create([
            'inventory_item_id' => $item->id,
            'action' => 'add',
            'quantity_changed' => $data['quantity'],
            'user_id' => Auth::id(),
        ]);

        return new InventoryItemResource($item);
    }

    public function deductStock(Request $request, InventoryItem $item)
    {
        $data = $request->validate([
            'quantity' => 'required|integer|min:1',
            'note' => 'nullable|string',
            'minimum_stock' => 'nullable|integer|min:0',
        ]);

        $item->decrement('quantity', $data['quantity']);

        $status = $item->quantity === 0 ? 'out_of_stock' : 'available';
        $item->update(['status' => $status]);

        if (isset($data['minimum_stock'])) {
            $item->update(['minimum_stock' => $data['minimum_stock']]);
        } else {
            $item->update(['minimum_stock' => $this->calculateMinStock([
                'average_daily_usage' => $item->average_daily_usage,
                'minimum_stock' => $item->minimum_stock,
            ], $item)]);
        }

        InventoryLog::create([
            'inventory_item_id' => $item->id,
            'action' => 'deduct',
            'quantity_changed' => -$data['quantity'],
            'user_id' => Auth::id(),
        ]);

        return new InventoryItemResource($item);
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
        $data = $request->validate([
            'price' => 'required|numeric|min:0',
        ]);

        $oldPrice = $item->price;

        $item->update(['price' => $data['price']]);

        $this->logAudit('update', 'inventory_items', $item->id, ['price' => $oldPrice], ['price' => $item->price]);

        return new InventoryItemResource($item);
    }
}
