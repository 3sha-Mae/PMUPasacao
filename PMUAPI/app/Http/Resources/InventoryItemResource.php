<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class InventoryItemResource extends JsonResource
{
    public function toArray($request): array
    {
        $stockStatus = $this->stockStatus();
        $action = match ($stockStatus) {
            'damaged' => 'Inspect or repair',
            'inactive' => 'Review item status',
            'out_of_stock' => $this->isEquipment() ? 'Check equipment availability' : 'Restock now',
            'low_stock' => $this->isEquipment() ? 'Check equipment availability' : 'Refill or purchase stock',
            default => $this->minimum_stock > 0 ? 'No restock needed' : 'Set minimum stock',
        };

        return [
            'id' => $this->id,
            'item_name' => $this->item_name,
            'category' => $this->category,
            'category_type' => $this->category_type,
            'quantity' => $this->quantity,
            'unit' => $this->unit,
            'minimum_stock' => $this->minimum_stock,
            'reorder_quantity' => $this->reorder_quantity,
            'average_daily_usage' => (float) $this->average_daily_usage,
            'price' => (float) $this->price,
            'status' => $this->status,
            'stock_status' => $stockStatus,
            'recommended_action' => $action,
            'days_remaining' => $this->average_daily_usage > 0
                ? (float) ($this->quantity / $this->average_daily_usage)
                : null,
            'created_at' => $this->created_at,
        ];
    }
}
