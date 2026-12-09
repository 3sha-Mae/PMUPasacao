<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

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
        'restock_target',
        'low_stock_threshold',
        'reorder_quantity',
        'average_daily_usage',
        'price',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'minimum_stock' => 'integer',
        'restock_target' => 'integer',
        'low_stock_threshold' => 'integer',
        'reorder_quantity' => 'integer',
        'average_daily_usage' => 'float',
        'price' => 'decimal:2',
        'restock_requested_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (InventoryItem $item) {
            if ($item->isDirty('restock_target')
                && $item->restock_target !== null && $item->restock_target < $item->minimum_stock) {
                throw ValidationException::withMessages(['restock_target' => 'Maximum stock must be at least the minimum stock.']);
            }

            if ($item->isDirty('low_stock_threshold')
                && $item->replenishmentTarget() !== null && $item->low_stock_threshold !== null
                && $item->low_stock_threshold >= $item->replenishmentTarget()) {
                throw ValidationException::withMessages(['low_stock_threshold' => 'Low-stock threshold must be below maximum stock.']);
            }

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
            $this->quantity <= 0 => 'out_of_stock',
            $this->quantity < (int) $this->minimum_stock => 'low_stock',
            default => 'available',
        };
    }

    public function lowStockThreshold(): int
    {
        return max(0, (int) $this->minimum_stock - 1);
    }

    public function replenishmentTarget(): ?int
    {
        return max((int) $this->restock_target, (int) $this->minimum_stock) ?: null;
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

        $minimum = 'COALESCE(minimum_stock, 0)';

        return match ($status) {
            'out_of_stock' => $query->where('quantity', '<=', 0),
            'low_stock' => $query->where('quantity', '>', 0)->whereRaw("quantity < {$minimum}"),
            'available' => $query->where('quantity', '>', 0)->whereRaw("quantity >= {$minimum}"),
        };
    }
}
