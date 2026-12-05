<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RevenueSummaryController extends Controller
{
    public function show(Request $request)
    {
        $period = $request->validate([
            'year' => 'nullable|integer|between:1900,9999',
            'month' => 'nullable|integer|between:1,12',
        ]);
        $year = $period['year'] ?? null;
        $month = $period['month'] ?? null;
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $yearExpression = $sqlite ? "CAST(strftime('%Y', transaction_date) AS INTEGER)" : 'YEAR(transaction_date)';
        $monthExpression = $sqlite ? "CAST(strftime('%m', transaction_date) AS INTEGER)" : 'MONTH(transaction_date)';
        $transactions = Transaction::query()->completed()
            ->when($year, fn ($query) => $query->whereYear('transaction_date', $year))
            ->when($month, fn ($query) => $query->whereMonth('transaction_date', $month))
            ->toBase()
            ->selectRaw("$yearExpression as year, $monthExpression as month, SUM(total_amount) as revenue, COUNT(*) as transactions")
            ->groupByRaw("$yearExpression, $monthExpression")
            ->get()
            ->keyBy(fn ($row) => sprintf('%04d-%02d', $row->year, $row->month));
        $expenses = DB::table('monthly_operating_expenses')
            ->when($year, fn ($query) => $query->where('year', $year))
            ->when($month, fn ($query) => $query->where('month', $month))
            ->get()
            ->keyBy(fn ($row) => sprintf('%04d-%02d', $row->year, $row->month));

        $periods = $transactions->keys()->merge($expenses->keys())->unique()->sort()->values();
        if ($year) {
            $periods = collect($month ? [$month] : range(1, 12))
                ->map(fn ($number) => sprintf('%04d-%02d', $year, $number));
        } elseif ($periods->isNotEmpty()) {
            // Include missing months between the first and last observed period.
            $cursor = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $periods->first());
            $last = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $periods->last());
            $periods = collect();
            for (; $cursor <= $last; $cursor = $cursor->addMonth()) {
                if (! $month || $cursor->month === (int) $month) {
                    $periods->push($cursor->format('Y-m'));
                }
            }
        }

        $monthly = $periods->map(function ($period) use ($transactions, $expenses) {
            $transaction = $transactions->get($period);
            $expense = $expenses->get($period);

            return [
                'period' => $period,
                'revenue' => $transaction ? (float) $transaction->revenue : null,
                'transactions' => (int) ($transaction->transactions ?? 0),
                'expenses' => $expense ? (float) $expense->amount : null,
            ];
        });
        $revenue = round($monthly->sum('revenue'), 2);
        $complete = $monthly->isNotEmpty() && $monthly->every(fn ($row) => $row['expenses'] !== null);
        $moneyOut = $complete ? round($monthly->sum('expenses'), 2) : null;

        return response()->json([
            'total_revenue' => $revenue,
            'transactions' => $monthly->sum('transactions'),
            'money_out' => $moneyOut,
            'profit' => $complete ? round($revenue - $moneyOut, 2) : null,
            'monthly' => $monthly,
        ]);
    }

    public function recordExpense(Request $request)
    {
        $period = $request->validate([
            'year' => 'required|integer|between:1900,9999',
            'month' => 'required|integer|between:1,12',
            'amount' => 'required|numeric|decimal:0,2|min:0|max:999999999999.99',
        ]);

        DB::table('monthly_operating_expenses')->upsert(
            [$period + ['created_at' => now(), 'updated_at' => now()]],
            ['year', 'month'],
            ['amount', 'updated_at'],
        );

        return response()->noContent();
    }
}
