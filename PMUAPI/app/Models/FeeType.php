<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class FeeType extends Model
{
    use HasFactory;

    public const RETIRED_RECORDING_FEES = [
        'inspection', 'regulatory', 'cash tickets', 'cash tickets (ppa)', 'cash tickets (pmu)',
    ];

    public function scopeRecordable(Builder $query): Builder
    {
        return $query->whereNotIn(DB::raw('LOWER(TRIM(fee_name))'), self::RETIRED_RECORDING_FEES);
    }

    public function isRecordable(): bool
    {
        return !in_array(strtolower(trim($this->fee_name)), self::RETIRED_RECORDING_FEES, true);
    }

    protected $fillable = ['fee_name', 'base_rate', 'unit'];

    protected $casts = [
        'base_rate' => 'decimal:2',
    ];

    public function transactionItems(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }
}
