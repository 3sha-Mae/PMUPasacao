<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\RevenueHistory;
use App\Models\Stakeholder;
use App\Models\Transaction;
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
        $revenue = Transaction::query()->completed()
            ->where('transaction_date', '>=', $now->startOfYear()->toDateString())
            ->where('transaction_date', '<', $tomorrow)
            ->selectRaw(
                'SUM(CASE WHEN transaction_date >= ? THEN total_amount ELSE 0 END) AS today_revenue,
                 SUM(CASE WHEN transaction_date >= ? THEN total_amount ELSE 0 END) AS monthly_revenue,
                 SUM(total_amount) AS yearly_revenue',
                [$today, $now->startOfMonth()->toDateString()]
            )
            ->toBase()->first();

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
                $q->whereRaw('quantity <= minimum_stock')
                  ->orWhere('status', 'damaged');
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
        $year = $request->query('year');
        $month = $request->query('month');

        $query = $this->revenueByFeeSource();

        if ($year) {
            $query->whereYear('transactions.transaction_date', $year);
        }
        if ($month) {
            $query->whereMonth('transactions.transaction_date', $month);
        }

        return response()->json($query->get());
    }

    private function revenueByFeeSource(): Builder
    {
        return DB::table('transaction_items')
            ->join('fee_types', 'fee_types.id', '=', 'transaction_items.fee_type_id')
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->selectRaw('fee_types.fee_name as source, SUM(transaction_items.subtotal) as amount, COUNT(*) as count')
            ->groupBy('fee_types.fee_name')
            ->orderBy('fee_types.fee_name');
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
            $rows = $this->revenueByFeeSource()
                ->selectRaw('DATE(transactions.transaction_date) as day')
                ->groupByRaw('DATE(transactions.transaction_date)')
                ->where('transactions.transaction_date', '>=', $period['start']->toDateString())
                ->where('transactions.transaction_date', '<', $end->toDateString())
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

        $query = DB::table('transaction_items')
            ->join('fee_types', 'fee_types.id', '=', 'transaction_items.fee_type_id')
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id');

        if ($type === 'daily' && $date) {
            $query->whereDate('transactions.transaction_date', $date);
        } elseif ($type === 'monthly' && $month) {
            $query->whereMonth('transactions.transaction_date', $month);
        } elseif ($type === 'yearly' && $year) {
            $query->whereYear('transactions.transaction_date', $year);
        }

        $query->selectRaw('fee_types.fee_name as source, SUM(transaction_items.subtotal) as amount, COUNT(*) as count');

        $rows = $query->groupBy('fee_types.fee_name')->get();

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

        // Return as Excel file download
        $headers = [
            'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition: attachment; filename="' . $filename . '"',
            'Cache-Control: max-age=0',
        ];

        $writer = new Xlsx($spreadsheet);
        $response = $writer->stream('php://output');
        foreach ($headers as $header) {
            $response->header(explode(':', $header)[0], explode(':', $header)[1]);
        }

        return $response;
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
