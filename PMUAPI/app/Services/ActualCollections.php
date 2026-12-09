<?php

namespace App\Services;

use App\Models\Transaction;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ActualCollections
{
    public function days(): Builder
    {
        $receipts = Transaction::query()->completed()->toBase()
            ->leftJoin('daily_collection_summaries as imported', 'imported.collection_date', '=', DB::raw('DATE(transactions.transaction_date)'))
            ->selectRaw('DATE(transactions.transaction_date) AS revenue_date, SUM(CASE WHEN imported.collection_date IS NULL THEN total_amount ELSE 0 END) AS amount, COUNT(*) AS receipts, 0 AS imported_day')
            ->groupByRaw('DATE(transactions.transaction_date)');
        $imported = DB::table('daily_collection_summaries')
            ->selectRaw('collection_date AS revenue_date, amount, 0 AS receipts, 1 AS imported_day');

        $totals = DB::query()->fromSub($receipts->unionAll($imported), 'daily_amounts')
            ->selectRaw('revenue_date, SUM(amount) AS total_revenue, SUM(receipts) AS transaction_count, MAX(imported_day) AS imported')
            ->groupBy('revenue_date');

        return DB::query()->fromSub($totals, 'actual_collections');
    }

    public function feeRows(): Builder
    {
        $receipts = DB::table('transaction_items')
            ->join('fee_types', 'fee_types.id', '=', 'transaction_items.fee_type_id')
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->leftJoin('daily_collection_summaries as imported', 'imported.collection_date', '=', DB::raw('DATE(transactions.transaction_date)'))
            ->where('transactions.status', 'completed')
            ->selectRaw('DATE(transactions.transaction_date) AS revenue_date, fee_types.fee_name AS source, CASE WHEN imported.collection_date IS NULL THEN transaction_items.subtotal ELSE 0 END AS revenue, 1 AS fee_count');
        $imported = DB::table('daily_collection_fees')
            ->selectRaw("collection_date AS revenue_date, CASE WHEN fee_source IN ('Cash Tickets (PPA)', 'Cash Tickets (PMU)') THEN 'Cash Tickets' ELSE fee_source END AS source, amount AS revenue, 0 AS fee_count");

        return DB::query()->fromSub($receipts->unionAll($imported), 'fee_amounts');
    }

    public function byFee(bool $useHistoricalLabels = false): Builder
    {
        $rows = $this->feeRows();
        if ($useHistoricalLabels) {
            $rows = DB::query()->fromSub($rows->selectRaw(
                "revenue_date, revenue, fee_count,
                CASE WHEN revenue_date >= ? AND revenue_date < ? THEN
                    CASE LOWER(TRIM(source))
                        WHEN 'entrance' THEN 'Fish Unloading'
                        WHEN 'inspection' THEN 'Wharfage'
                        WHEN 'cash tickets' THEN 'Entrance'
                        ELSE source
                    END
                ELSE source END AS source",
                ['2020-01-01', '2026-01-01'],
            ), 'reporting_fee_amounts');
        }

        return $rows
            ->selectRaw('source, SUM(revenue) AS amount, SUM(fee_count) AS count')
            ->groupBy('source')->orderBy('source');
    }

    public function reportFees(int $year, ?int $month = null): Collection
    {
        return $this->byFee()
            ->selectRaw('revenue_date')
            ->groupBy('revenue_date')
            ->whereYear('revenue_date', $year)
            ->when($month, fn ($query) => $query->whereMonth('revenue_date', $month))
            ->get()
            ->groupBy(fn ($row) => $month ? $row->revenue_date : substr($row->revenue_date, 0, 7))
            ->map(fn ($rows) => $rows->groupBy('source')->map(fn ($fees) => (float) $fees->sum('amount')));
    }
}
