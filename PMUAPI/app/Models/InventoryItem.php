<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'item_name',
        'category',
        'category_type',
        'quantity',
        'unit',
        'status',
        'minimum_stock',
        'reorder_quantity',
        'average_daily_usage',
        'price',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'minimum_stock' => 'integer',
        'reorder_quantity' => 'integer',
        'average_daily_usage' => 'float',
        'price' => 'decimal:2',
        'restock_requested_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (InventoryItem $item) {
            if ($item->restock_requested_at !== null && !$item->hasStockShortage()) {
                $item->restock_requested_at = null;
                $item->restock_requested_by = null;
            }
        });
    }

    public function logs(): HasMany
    {
        return $this->hasMany(InventoryLog::class);
    }

    public function isEquipment(): bool
    {
        return $this->category_type === 'equipment' || strcasecmp($this->category, 'Equipment') === 0;
    }

    public function stockStatus(): string
    {
        return match (true) {
            in_array($this->status, ['inactive', 'damaged'], true) => $this->status,
            $this->quantity <= 0 => 'out_of_stock',
            $this->quantity <= $this->minimum_stock => 'low_stock',
            default => 'available',
        };
    }

    public function hasStockShortage(): bool
    {
        return in_array($this->stockStatus(), ['low_stock', 'out_of_stock'], true);
    }

    public function scopeWithStockStatus(Builder $query, string $status): Builder
    {
        if (!in_array($status, ['available', 'low_stock', 'out_of_stock'], true)) {
            return $query->where('status', $status);
        }

        $query->whereNotIn('status', ['inactive', 'damaged']);

        return match ($status) {
            'out_of_stock' => $query->where('quantity', '<=', 0),
            'low_stock' => $query->where('quantity', '>', 0)->whereColumn('quantity', '<=', 'minimum_stock'),
            'available' => $query->where('quantity', '>', 0)->whereColumn('quantity', '>', 'minimum_stock'),
        };
    }
}
