<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FeeType;
use App\Models\InventoryItem;
use App\Models\RevenueHistory;
use App\Models\Stakeholder;
use App\Models\Transaction;
use App\Services\ActualCollections;
use Carbon\CarbonImmutable;
use Carbon\WeekDay;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;

class DashboardController extends Controller
{
    public function index()
    {
        $now = now('Asia/Manila')->toImmutable();
        $today = $now->toDateString();
        $tomorrow = $now->addDay()->toDateString();
        $revenue = app(ActualCollections::class)->days()
            ->where('revenue_date', '>=', $now->startOfYear()->toDateString())
            ->where('revenue_date', '<', $tomorrow)
            ->selectRaw(
                'SUM(CASE WHEN revenue_date >= ? THEN total_revenue ELSE 0 END) AS today_revenue,
                 SUM(CASE WHEN revenue_date >= ? THEN total_revenue ELSE 0 END) AS monthly_revenue,
                 SUM(total_revenue) AS yearly_revenue',
                [$today, $now->startOfMonth()->toDateString()]
            )
            ->first();

        $latestWeather = DB::table('weather_data')
            ->orderByDesc('weather_date')
            ->first(['weather_date', 'temperature', 'rainfall_mm', 'wind_speed']);

        return response()->json([
            'today_revenue' => (float) $revenue->today_revenue,
            'monthly_revenue' => (float) $revenue->monthly_revenue,
            'yearly_revenue' => (float) $revenue->yearly_revenue,
            'revenue_as_of' => $now->toIso8601String(),
            'transactions_today' => Transaction::where('transaction_date', '>=', $today)
                ->where('transaction_date', '<', $tomorrow)->count(),
            'active_stakeholders' => Stakeholder::where('status', 'active')->count(),
            'low_stock_items' => InventoryItem::where(function ($q) {
                $q->where(fn ($stock) => $stock->withStockStatus('low_stock'))
                  ->orWhere(fn ($stock) => $stock->withStockStatus('out_of_stock'));
            })->count(),
            'latest_weather' => $latestWeather ? [
                'weather_date' => $latestWeather->weather_date,
                'temperature' => (float) $latestWeather->temperature,
                'rainfall_mm' => (float) $latestWeather->rainfall_mm,
                'wind_speed' => (float) $latestWeather->wind_speed,
            ] : null,
        ]);
    }

    public function revenueTrend(Request $request)
    {
        $limit = (int) $request->query('limit', 500);
        $limit = min($limit, 1000);

        return response()->json(
            RevenueHistory::orderBy('revenue_date')
                ->take($limit)
                ->get(['revenue_date', 'total_revenue', 'transaction_count'])
        );
    }

    public function revenueBreakdown(Request $request)
    {
        $period = $request->validate([
            'year' => 'nullable|integer|between:1900,9999',
            'month' => 'nullable|integer|between:1,12',
        ]);

        $query = $this->displayedRevenueByFeeSource(useHistoricalLabels: true);

        if (isset($period['year'])) {
            $query->whereYear('revenue_date', $period['year']);
        }
        if (isset($period['month'])) {
            $query->whereMonth('revenue_date', $period['month']);
        }

        return response()->json($query->get());
    }

    public function recommendServiceActions(Request $request)
    {
        $period = $request->validate([
            'year' => 'nullable|required_with:month|integer|between:1900,9998',
            'month' => 'nullable|required_with:year|integer|between:1,12',
        ]);
        $today = CarbonImmutable::today('Asia/Manila');
        $currentMonth = $today->startOfMonth();
        $start = isset($period['year'], $period['month'])
            ? CarbonImmutable::createMidnightDate((int) $period['year'], (int) $period['month'], 1, 'Asia/Manila')
            : $currentMonth;

        $currentThrough = $start->eq($currentMonth)
            ? app(ActualCollections::class)->days()
                ->whereBetween('revenue_date', [$currentMonth->toDateString(), $today->toDateString()])
                ->max('revenue_date')
            : null;
        if (!isset($period['month']) && !$currentThrough) {
            $start = $currentMonth->subMonth();
        }

        $nextMonth = $start->addMonth();
        $closed = $today->gte($nextMonth);
        $historyMonths = collect([$start->subMonthsNoOverflow(2), $start->subMonthNoOverflow()]);
        $periodDetails = [
            'period' => $start->format('F Y'),
            'period_key' => $start->format('Y-m'),
            'closed' => $closed,
            'history_periods' => $historyMonths->map(fn ($month) => $month->format('F Y'))->all(),
        ];
        if (!$closed && !$currentThrough) {
            return response()->json([
                ...$periodDetails, 'through' => null, 'services' => [],
            ]);
        }

        $matchedDays = $closed ? null : min(
            CarbonImmutable::parse($currentThrough, $today->timezone)->day,
            $historyMonths->min('daysInMonth'),
        );
        $through = $closed ? $nextMonth->subDay() : $start->addDays($matchedDays - 1);
        $selected = $this->serviceRevenueBetween($start, $through);
        $history = $historyMonths->map(fn ($month) => $this->serviceRevenueBetween(
            $month, $closed ? $month->endOfMonth() : $month->addDays($matchedDays - 1)
        ));
        $hasComparablePeriods = $history->every(fn ($month) => $month->isNotEmpty());

        $actions = [
            'Rental' => [
                'Promote available spaces. Follow up with interested renters.',
                'Maintain rental spaces. Follow up on rent payments.',
            ],
            'Entrance' => [
                'Collect all applicable entry fees from visitors and vehicle operators. Record each payment.',
                'Monitor entry points. Continue collecting all applicable entry fees.',
            ],
            'Parking' => [
                'Organize the parking areas. Collect and record fees for vehicles subject to parking charges.',
                'Keep parking areas organized. Monitor fee collections.',
            ],
            'Storage' => [
                'Let customers know which spaces are available for temporary storage.',
                'Keep storage areas clean and safe. Record each storage fee.',
            ],
            'Usage' => [
                'Coordinate vessel arrivals and departures. Verify vessel details. Check that usage fees were collected.',
                'Stay in touch with vessel operators. Continue checking usage fees.',
            ],
            'Wharfage' => [
                'Confirm cargo weights with the owners before collecting wharfage fees.',
                'Continue monitoring cargo. Record each shipment’s weight and fee accurately.',
            ],
            'Fish Unloading' => [
                'Coordinate unloading with vessel operators, traders, and truck operators. Count every tub subject to a fee.',
                'Keep unloading organized. Check that the fees match the tub counts.',
            ],
            'Auxiliary Invoice' => [
                'Remind traders and buyers to obtain the required invoices before transporting fish.',
                'Process invoices promptly. Check each invoice against the applicable fees.',
            ],
            'Accreditation' => [
                'Remind new stakeholders to register. Remind existing stakeholders to renew their accreditation.',
                'Continue sending renewal reminders. Keep stakeholder records up to date.',
            ],
        ];

        $services = collect($actions)->map(function (array $recommendations, string $service) use ($selected, $history, $hasComparablePeriods) {
            $actual = $selected->isEmpty() ? null : round((float) $selected->get($service, 0), 2);
            $baseline = $hasComparablePeriods
                ? round($history->avg(fn ($month) => (float) $month->get($service, 0)), 2) : null;

            $status = match (true) {
                $actual === null || $baseline === null || $baseline <= 0 => 'Insufficient history',
                $actual < $baseline => 'Improve',
                default => 'Maintain',
            };

            return [
                'service' => $service,
                'revenue' => $actual,
                'baseline' => $baseline,
                'status' => $status,
                'action' => match ($status) {
                    'Improve' => $recommendations[0],
                    'Maintain' => $recommendations[1],
                    default => match (true) {
                        $actual === null => 'Confirm this month’s fee collections. Record them before assessing performance.',
                        $baseline === null => 'Reconcile fee collections for the two comparison months.',
                        default => 'Check whether this service collected any fees in the previous two months.',
                    },
                },
            ];
        })->values();

        return response()->json([
            ...$periodDetails,
            'through' => $through->toDateString(),
            'services' => $services,
        ]);
    }

    private function serviceRevenueBetween(CarbonImmutable $start, CarbonImmutable $end): \Illuminate\Support\Collection
    {
        return $this->revenueByFeeSource()
            ->where('revenue_date', '>=', $start->toDateString())
            ->where('revenue_date', '<', $end->addDay()->toDateString())
            ->pluck('amount', 'source');
    }

    private function revenueByFeeSource(): Builder
    {
        return app(ActualCollections::class)->byFee();
    }

    private function displayedRevenueByFeeSource(bool $useHistoricalLabels = false): Builder
    {
        return app(ActualCollections::class)->byFee($useHistoricalLabels)->where(function (Builder $query) {
            $query->whereYear('revenue_date', '<>', 2026)
                ->orWhereNotIn(DB::raw('LOWER(TRIM(source))'), FeeType::RETIRED_RECORDING_FEES);
        });
    }

    public function compareRevenue(Request $request)
    {
        $today = CarbonImmutable::today('Asia/Manila');
        $input = $request->validate([
            'unit' => 'required|in:day,week,month',
            'first' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:'.$today->toDateString(),
            'second' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:'.$today->toDateString(),
        ]);

        $periods = [];
        foreach (['first', 'second'] as $key) {
            $day = CarbonImmutable::parse($input[$key], $today->timezone);
            [$start, $end] = match ($input['unit']) {
                'week' => [$day->startOfWeek(WeekDay::Monday), $day->startOfWeek(WeekDay::Monday)->addWeek()],
                'month' => [$day->startOfMonth(), $day->startOfMonth()->addMonth()],
                default => [$day, $day->addDay()],
            };
            $periods[$key] = ['start' => $start, 'end' => $end, 'available' => $end->min($today->addDay())];
        }
        if ($periods['first']['start']->equalTo($periods['second']['start'])) {
            throw ValidationException::withMessages(['second' => 'Choose two different periods.']);
        }

        $matchedDays = null;
        if ($periods['first']['available']->lt($periods['first']['end'])
            || $periods['second']['available']->lt($periods['second']['end'])) {
            $matchedDays = min(
                (int) $periods['first']['start']->diffInDays($periods['first']['available']),
                (int) $periods['second']['start']->diffInDays($periods['second']['available']),
            );
        }

        $totals = [];
        $sources = [];
        $daily = [];
        foreach ($periods as $key => $period) {
            $end = $matchedDays === null ? $period['end'] : $period['start']->addDays($matchedDays);
            $rows = $this->displayedRevenueByFeeSource()
                ->selectRaw('revenue_date as day')
                ->groupByRaw('revenue_date')
                ->where('revenue_date', '>=', $period['start']->toDateString())
                ->where('revenue_date', '<', $end->toDateString())
                ->get();
            $sources[$key] = $rows->groupBy('source')->map(fn ($days) => (object) [
                'amount' => round($days->sum('amount'), 2),
                'count' => $days->sum('count'),
            ]);
            $daily[$key] = $rows->sortBy('day')->values()->map(fn ($row) => [
                'date' => $row->day,
                'source' => $row->source,
                'amount' => (float) $row->amount,
            ]);
            $totals[$key] = [
                'start' => $period['start']->toDateString(),
                'through' => $end->subDay()->toDateString(),
                'period_end' => $period['end']->subDay()->toDateString(),
                'to_date' => $today->lt($period['end']),
                'amount' => round($sources[$key]->sum('amount'), 2),
                'fee_items' => (int) $sources[$key]->sum('count'),
            ];
        }

        $bySource = $sources['first']->keys()->merge($sources['second']->keys())->unique()->map(function ($name) use ($sources) {
            $firstRow = $sources['first']->get($name);
            $secondRow = $sources['second']->get($name);
            $first = (float) ($firstRow->amount ?? 0);
            $second = (float) ($secondRow->amount ?? 0);

            return [
                'source' => $name,
                'first' => $first,
                'second' => $second,
                'change' => round($second - $first, 2),
                'first_fee_items' => (int) ($firstRow->count ?? 0),
                'second_fee_items' => (int) ($secondRow->count ?? 0),
            ];
        })->sortByDesc(fn ($row) => abs($row['change']))->values();

        $change = round($totals['second']['amount'] - $totals['first']['amount'], 2);

        return response()->json([
            ...$totals,
            'matched_days' => $matchedDays,
            'change' => $change,
            'percent_change' => $totals['first']['amount'] > 0
                ? round($change / $totals['first']['amount'] * 100, 2) : null,
            'sources' => $bySource,
            'daily' => $daily,
        ]);
    }

    public function exportTransactionReport(Request $request)
    {
        $type = $request->query('type');
        $date = $request->query('date');
        $month = $request->query('month');
        $year = $request->query('year');

        $query = $this->revenueByFeeSource();

        if ($type === 'daily' && $date) {
            $query->whereDate('revenue_date', $date);
        } elseif ($type === 'monthly' && $month) {
            $query->whereMonth('revenue_date', $month);
        } elseif ($type === 'yearly' && $year) {
            $query->whereYear('revenue_date', $year);
        }

        $rows = $query->get();

        // Generate Excel file using PhpSpreadsheet
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Transaction Report');

        // Add headers
        $sheet->setCellValue('A1', 'Fee Type');
        $sheet->setCellValue('B1', 'Total Amount');
        $sheet->setCellValue('C1', 'Transaction Count');

        // Add data
        $row = 2;
        foreach ($rows as $rowData) {
            $sheet->setCellValue('A' . $row, $rowData->source);
            $sheet->setCellValue('B' . $row, $rowData->amount);
            $sheet->setCellValue('C' . $row, $rowData->count);
            $row++;
        }

        // Set column widths
        $sheet->getColumnDimension('A')->setWidth(40);
        $sheet->getColumnDimension('B')->setWidth(20);
        $sheet->getColumnDimension('C')->setWidth(20);

        // Generate filename
        $filename = match ($type) {
            'daily' => "daily-report-" . $date . ".xlsx",
            'monthly' => "monthly-report-" . $month . ".xlsx",
            'yearly' => "yearly-report-" . $year . ".xlsx",
            default => "transaction-report.xlsx"
        };

        return response()->streamDownload(
            fn () => (new Xlsx($spreadsheet))->save('php://output'),
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    public function inventorySummary()
    {
        return response()->json([
            'total_items' => InventoryItem::count(),
            'by_status' => InventoryItem::selectRaw('status, COUNT(*) as count')
                ->groupBy('status')
                ->get(),
            'by_category_type' => InventoryItem::selectRaw('category_type, COUNT(*) as count')
                ->groupBy('category_type')
                ->get(),
        ]);
    }

    public function weatherRevenueCorrelation()
    {
        $correlations = DB::table('revenue_histories')
            ->leftJoin('weather_data', 'weather_data.weather_date', '=', 'revenue_histories.revenue_date')
            ->selectRaw('revenue_histories.revenue_date, revenue_histories.total_revenue, weather_data.rainfall_mm, weather_data.wind_speed, weather_data.temperature')
            ->orderBy('revenue_histories.revenue_date')
            ->get();

        $pairs = $correlations->filter(fn ($r) => $r->rainfall_mm !== null && $r->total_revenue > 0)->values();

        $rainCorr = $this->pearsonCorrelation(
            $pairs->pluck('rainfall_mm')->map(fn ($v) => (float) $v),
            $pairs->pluck('total_revenue')->map(fn ($v) => (float) $v)
        );

        $tempCorr = $this->pearsonCorrelation(
            $pairs->pluck('temperature')->map(fn ($v) => (float) $v),
            $pairs->pluck('total_revenue')->map(fn ($v) => (float) $v)
        );

        $windCorr = $this->pearsonCorrelation(
            $pairs->pluck('wind_speed')->map(fn ($v) => (float) $v),
            $pairs->pluck('total_revenue')->map(fn ($v) => (float) $v)
        );

        return response()->json([
            'correlations' => [
                'rainfall' => round($rainCorr, 4),
                'temperature' => round($tempCorr, 4),
                'wind_speed' => round($windCorr, 4),
                'data_points' => $pairs->count(),
            ],
        ]);
    }

    private function pearsonCorrelation($x, $y)
    {
        $n = $x->count();
        if ($n < 2) {
            return 0;
        }

        $meanX = $x->avg();
        $meanY = $y->avg();

        $sumXY = $x->zip($y)->sum(fn ($pair) => ($pair[0] - $meanX) * ($pair[1] - $meanY));
        $sumX2 = $x->sum(fn ($v) => ($v - $meanX) ** 2);
        $sumY2 = $y->sum(fn ($v) => ($v - $meanY) ** 2);

        $denominator = sqrt($sumX2 * $sumY2);
        if ($denominator == 0) {
            return 0;
        }

        return $sumXY / $denominator;
    }
}
