<?php

namespace App\Console\Commands;

use App\Models\RevenueHistory;
use App\Models\Transaction;
use App\Services\DailyTransactionRevenue;
use Illuminate\Console\Command;

class SyncRevenueHistories extends Command
{
    protected $signature = 'revenue:sync
        {--date= : Reconcile one date with transaction records (Y-m-d)}
        {--all : Reconcile every date with transaction records}
        {--dry-run : Count differences without changing stored figures}';

    protected $description = 'Compare or reconcile revenue history against completed transactions';

    public function handle(DailyTransactionRevenue $revenue): int
    {
        $date = $this->option('date');
        if (($date !== null) === $this->option('all')
            || ($date !== null && ! validator(['date' => $date], ['date' => 'date_format:Y-m-d'])->passes())) {
            $this->error('Specify one valid --date (Y-m-d) or --all.');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->compare($date);

            return self::SUCCESS;
        }

        $revenue->write(function () use ($date, $revenue) {
            $dates = $this->compare($date);
            $revenue->refresh($dates);
            $this->info('Reconciled '.count($dates).' transaction date(s).');
        });

        return self::SUCCESS;
    }

    private function compare(?string $date): array
    {
        $transactions = Transaction::query()->toBase()
            ->when($date, fn ($query) => $query->whereDate('transaction_date', $date))
            ->selectRaw(
                'DATE(transaction_date) as transaction_day, SUM(CASE WHEN status = ? THEN total_amount ELSE 0 END) as total,
                 SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed_count',
                ['completed', 'completed']
            )
            ->groupByRaw('DATE(transaction_date)')->get()->keyBy('transaction_day');

        $histories = RevenueHistory::query()->toBase()
            ->when($date, fn ($query) => $query->whereDate('revenue_date', $date))
            ->selectRaw('DATE(revenue_date) as revenue_day, SUM(total_revenue) as total, SUM(transaction_count) as transaction_count, COUNT(*) as copies')
            ->groupByRaw('DATE(revenue_date)')->get()->keyBy('revenue_day');

        $missing = 0;
        $different = 0;
        foreach ($transactions as $day => $actual) {
            $stored = $histories->get($day);
            if ($stored === null) {
                $missing++;
            } elseif ((int) $stored->copies !== 1
                || (int) $stored->transaction_count !== (int) $actual->completed_count
                || round((float) $stored->total, 2) !== round((float) $actual->total, 2)) {
                $different++;
            }
        }

        $this->table(['Result', 'Dates'], [
            ['Transaction records', $transactions->count()],
            ['Stored history differs', $different],
            ['Stored history missing', $missing],
            ['History without transaction records (preserved)', $histories->keys()->diff($transactions->keys())->count()],
        ]);

        return $transactions->keys()->all();
    }
}
