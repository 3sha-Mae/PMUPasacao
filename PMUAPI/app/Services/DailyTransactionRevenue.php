<?php

namespace App\Services;

use App\Models\RevenueHistory;
use App\Models\Transaction;
use App\Models\TransactionRevenue;
use App\Models\TransactionRevenueFeature;
use App\Models\WeatherData;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DailyTransactionRevenue
{
    public function write(Closure $callback): mixed
    {
        // Serialize snapshot rebuilds, including dates that have never had a receipt.
        return Cache::store('database')->lock('pmu:daily-transaction-revenue', 300)
            ->block(15, fn () => DB::transaction($callback, 3));
    }

    public function refresh(array $dates): void
    {
        $dates = array_values(array_unique($dates));
        if ($dates === []) {
            return;
        }

        foreach ($dates as $date) {
            $period = CarbonImmutable::parse($date);
            $totals = Transaction::query()->completed()->whereDate('transaction_date', $date)
                ->selectRaw('COUNT(*) as count, COALESCE(SUM(total_amount), 0) as total')
                ->first();
            $history = RevenueHistory::whereDate('revenue_date', $date);
            $row = (clone $history)->orderBy('id')->first() ?? new RevenueHistory(['revenue_date' => $date]);
            $row->fill(['total_revenue' => $totals->total, 'transaction_count' => $totals->count])->save();
            $history->where('id', '<>', $row->id)->delete();

            $weather = WeatherData::whereDate('weather_date', $date)->first();
            $snapshot = TransactionRevenue::whereDate('report_date', $date)->first() ?? new TransactionRevenue(['report_date' => $date]);
            $snapshot->fill([
                'revenue_target' => $totals->total,
                'log_revenue' => log(max((float) $totals->total, 0.0001)),
                'temp_celsius' => $weather?->temperature ?? $snapshot->temp_celsius,
                'precipitation_mm' => $weather?->rainfall_mm ?? $snapshot->precipitation_mm,
                'wind_speed' => $weather?->wind_speed ?? $snapshot->wind_speed,
                'year_num' => $period->year,
                'month_num' => $period->month,
                'day_num' => $period->day,
                'day_of_week' => $period->dayOfWeek + 1,
                'quarter_num' => $period->quarter,
                'is_weekend' => $period->isWeekend(),
                'is_month_start' => $period->day === 1,
                'is_month_end' => $period->day === $period->daysInMonth,
            ])->save();
        }

        $this->refreshFeatures($dates);
    }

    private function refreshFeatures(array $dates): void
    {
        $affected = [];
        foreach ($dates as $date) {
            $day = CarbonImmutable::parse($date);
            for ($offset = 0; $offset < 30; $offset++) {
                $affected[$day->addDays($offset)->toDateString()] = true;
            }
            $affected[$day->addDays(365)->toDateString()] = true;
        }

        $targets = TransactionRevenue::whereDate('report_date', '>=', CarbonImmutable::parse(min($dates))->subDays(365))
            ->whereDate('report_date', '<=', max(array_keys($affected)))->get(['report_date', 'revenue_target'])->mapWithKeys(
            fn (TransactionRevenue $row) => [$row->report_date->toDateString() => (float) $row->revenue_target]
        );

        $features = [];
        $now = now();
        foreach ($targets->only(array_keys($affected)) as $date => $target) {
            $day = CarbonImmutable::parse($date);
            $rolling = [$target];
            for ($offset = 1; $offset < 30; $offset++) {
                $previous = $targets->get($day->subDays($offset)->toDateString());
                if ($previous !== null) {
                    $rolling[$offset] = $previous;
                }
            }
            $week = array_filter($rolling, fn ($offset) => $offset < 7, ARRAY_FILTER_USE_KEY);
            $features[] = [
                'report_date' => $date,
                'revenue_lag_1d' => $targets->get($day->subDay()->toDateString()),
                'revenue_lag_7d' => $targets->get($day->subDays(7)->toDateString()),
                'revenue_lag_365d' => $targets->get($day->subDays(365)->toDateString()),
                'revenue_rolling_7d_mean' => array_sum($week) / count($week),
                'revenue_rolling_30d_mean' => array_sum($rolling) / count($rolling),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($features, 300) as $batch) {
            TransactionRevenueFeature::upsert($batch, ['report_date'], [
                'revenue_lag_1d', 'revenue_lag_7d', 'revenue_lag_365d',
                'revenue_rolling_7d_mean', 'revenue_rolling_30d_mean', 'updated_at',
            ]);
        }
    }
}
