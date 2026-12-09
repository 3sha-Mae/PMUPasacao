<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\RevenueForecastAmira;
use App\Models\RevenueForecastLinearRegression;
use App\Models\RevenueForecastSamira;
use App\Services\ActualCollections;
use App\Models\WeatherData;
use App\Services\WeatherService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ForecastController extends Controller
{
    use LogsAudit;

    public function index(WeatherService $weather)
    {
        $query = RevenueForecastSamira::orderBy('forecast_date');

        if (request()->has('page')) {
            $forecasts = $query->paginate(request('per_page', 10));
        } else {
            $forecasts = $query->get();
        }

        $dates = $forecasts->pluck('forecast_date')->map(fn ($d) => $d->toDateString())->unique();
        $weather->ensureWeatherForDates($dates->toArray());

        $weatherMap = WeatherData::whereIn('weather_date', $dates)
            ->get()
            ->keyBy('weather_date');

        if (request()->has('page')) {
            $forecasts->getCollection()->transform(fn ($f) => $this->toRow($f, $weatherMap));
            return response()->json($forecasts);
        }

        return response()->json(
            $forecasts->map(fn ($f) => $this->toRow($f, $weatherMap))
        );
    }

    public function table(WeatherService $weather)
    {
        $query = RevenueForecastSamira::orderBy('forecast_date');

        if (request()->has('page')) {
            $forecasts = $query->paginate(request('per_page', 10));
        } else {
            $forecasts = $query->get();
        }

        $dates = $forecasts->pluck('forecast_date')->map(fn ($d) => $d->toDateString())->unique();
        $weather->ensureWeatherForDates($dates->toArray());

        $weatherMap = WeatherData::whereIn('weather_date', $dates)
            ->get()
            ->keyBy('weather_date');

        if (request()->has('page')) {
            $forecasts->getCollection()->transform(fn ($f) => [
                'period' => $f->forecast_date->format('M Y'),
                'forecast_date' => $f->forecast_date,
                'projected_revenue' => $f->predicted_revenue,
                'season' => $f->season,
                'weather' => $weatherMap[$f->forecast_date->toDateString()] ?? null,
            ]);
            return response()->json($forecasts);
        }

        return response()->json(
            $forecasts->map(fn ($f) => [
                'period' => $f->forecast_date->format('M Y'),
                'forecast_date' => $f->forecast_date,
                'projected_revenue' => $f->predicted_revenue,
                'season' => $f->season,
                'weather' => $weatherMap[$f->forecast_date->toDateString()] ?? null,
            ])
        );
    }

    protected function toRow($f, \Illuminate\Support\Collection $weatherMap): array
    {
        return [
            'id' => $f->id,
            'period' => $f->forecast_date->format('M Y'),
            'forecast_date' => $f->forecast_date,
            'predicted_revenue' => $f->predicted_revenue,
            'season' => $f->season,
            'model_version' => $f->model_version,
            'weather' => $weatherMap[$f->forecast_date->toDateString()] ?? null,
        ];
    }

    public function planningRevenueComparison(Request $request)
    {
        return $this->comparePeriodRevenue($request, true);
    }

    public function revenueComparison(Request $request)
    {
        return $this->comparePeriodRevenue($request, false);
    }

    private function comparePeriodRevenue(Request $request, bool $originalArchivedForecast)
    {
        $period = $request->validate([
            'year' => 'required|integer|between:1900,9998',
            'month' => 'nullable|integer|between:1,12',
        ]);
        $today = CarbonImmutable::today('Asia/Manila');
        $month = $period['month'] ?? null;
        $start = CarbonImmutable::createMidnightDate((int) $period['year'], (int) ($month ?? 1), 1, 'Asia/Manila');
        $end = $month ? $start->addMonth() : $start->addYear();
        $future = $start->isAfter($today);
        $archivedPeriod = $end->lte($today);
        $actualEnd = $future ? null : $end->min($today->addDay());
        $days = (int) $start->diffInDays($end);
        $elapsed = $actualEnd ? (int) $start->diffInDays($actualEnd) : 0;

        $forecast = RevenueForecastSamira::query()
            ->where('forecast_date', '>=', $start->toDateString())
            ->where('forecast_date', '<', $end->toDateString())
            ->orderBy('forecast_date')->orderByDesc('updated_at')->orderByDesc('id')
            ->get(['forecast_date', 'predicted_revenue', 'model_version', 'created_at', 'updated_at']);
        // Revisions after the period began cannot be used as its original forecast.
        $baseline = $forecast->filter(fn ($row) =>
            !in_array($row->model_version, [RevenueForecastSamira::RETROSPECTIVE_MODEL, RevenueForecastSamira::WORKBOOK_MODEL], true)
            && $row->created_at?->lt($start) && $row->updated_at?->lt($start)
        )->unique(fn ($row) => $row->forecast_date->toDateString());
        $projection = $archivedPeriod && $originalArchivedForecast
            ? $baseline : $forecast->unique(fn ($row) => $row->forecast_date->toDateString());
        $retrospectiveDays = $projection->where('model_version', RevenueForecastSamira::RETROSPECTIVE_MODEL)->count();
        $insufficientHistory = $archivedPeriod && $month && $projection->isEmpty()
            && ! $originalArchivedForecast && ! $this->hasRetrospectiveHistory($start);
        $comparable = $actualEnd ? $baseline->filter(fn ($row) =>
            $row->forecast_date->toDateString() < $actualEnd->toDateString()
        ) : collect();

        $actuals = $actualEnd ? app(ActualCollections::class)->days()
            ->where('revenue_date', '>=', $start->toDateString())
            ->where('revenue_date', '<', $actualEnd->toDateString())->get() : collect();
        $importedDays = (int) $actuals->sum('imported');
        $actual = $actualEnd && ($originalArchivedForecast || $actuals->isNotEmpty())
            ? round((float) $actuals->sum('total_revenue'), 2) : null;
        $projected = $projection->isEmpty() ? null : round((float) $projection->sum('predicted_revenue'), 2);
        $comparisonForecast = $elapsed > 0 && $comparable->count() === $elapsed
            ? round((float) $comparable->sum('predicted_revenue'), 2) : null;
        $variance = $comparisonForecast === null || $actual === null ? null : round($actual - $comparisonForecast, 2);

        $actualYears = app(ActualCollections::class)->days()
            ->selectRaw('SUBSTR(revenue_date, 1, 4) as transaction_year')
            ->distinct()->pluck('transaction_year')->map(fn ($year) => (int) $year)
            ->filter(fn ($year) => $year >= 1900 && $year !== 1970)->values();

        return response()->json([
            'actual_years' => $actualYears,
            'status' => $future ? 'future' : ($archivedPeriod ? 'past' : 'current'),
            'period_start' => $start->toDateString(),
            'period_end' => $end->subDay()->toDateString(),
            'actual_through' => $actualEnd?->subDay()->toDateString(),
            'actual_revenue' => $actual,
            'actual_imported_days' => $importedDays,
            'monthly_error_percent' => $month && $archivedPeriod && $importedDays === $days
                && $actual > 0 && $projection->count() === $days
                ? round(abs($projected - $actual) / $actual * 100, 2) : null,
            'projected_revenue' => $projected,
            'forecast_from' => $projection->first()?->forecast_date->toDateString(),
            'forecast_through' => $projection->last()?->forecast_date->toDateString(),
            'revenue_gap' => $actual !== null && $projection->count() === $days
                ? round($projected - $actual, 2) : null,
            'forecast_days' => $projection->count(),
            'retrospective_days' => $retrospectiveDays,
            'workbook_days' => $projection->where('model_version', RevenueForecastSamira::WORKBOOK_MODEL)->count(),
            'insufficient_history' => $insufficientHistory,
            'period_days' => $days,
            'comparison_forecast' => $comparisonForecast,
            'comparison_forecast_days' => $comparable->count(),
            'elapsed_days' => $elapsed,
            'variance' => $variance,
            'variance_percent' => $variance !== null && $comparisonForecast > 0 ? round($variance / $comparisonForecast * 100, 2) : null,
        ]);
    }

    private function hasRetrospectiveHistory(CarbonImmutable $start): bool
    {
        $history = DB::table('transaction_revenue')
            ->where('report_date', '>=', $start->subDays(365)->toDateString())
            ->where('report_date', '<', $start->toDateString())
            ->where('report_date', '<>', '1970-01-01')
            ->whereNotNull('revenue_target');

        return $history->count() >= 90 && $history->where('revenue_target', '>', 0)->exists();
    }

    public function chart()
    {
        return response()->json(
            RevenueForecastSamira::orderBy('forecast_date')
                ->get(['forecast_date', 'predicted_revenue', 'season'])
        );
    }

    public function show(Request $request, $forecast, WeatherService $weather)
    {
        $model = $request->query('model');
        if ($model) {
            $class = $this->getModelClass($model);
            $record = $class::find($forecast);
            if (! $record) {
                return response()->json(['error' => 'Forecast not found'], 404);
            }
            $weather->ensureWeatherForDates([$record->forecast_date->toDateString()]);
            $weatherData = WeatherData::where('weather_date', $record->forecast_date->toDateString())->first();
            return response()->json([
                'id' => $record->id,
                'forecast_date' => $record->forecast_date,
                'predicted_revenue' => $record->predicted_revenue,
                'season' => $record->season,
                'model_version' => $record->model_version,
                'weather' => $weatherData,
            ]);
        }

        // Default: look up in revenue_forecasts_samira table
        $record = RevenueForecastSamira::find($forecast);
        if (! $record) {
            return response()->json(['error' => 'Forecast not found'], 404);
        }
        $weather->ensureWeatherForDates([$record->forecast_date->toDateString()]);
        $weatherData = WeatherData::where('weather_date', $record->forecast_date->toDateString())->first();

        return response()->json([
            'id' => $record->id,
            'forecast_date' => $record->forecast_date,
            'predicted_revenue' => $record->predicted_revenue,
            'season' => $record->season,
            'model_version' => $record->model_version,
            'weather' => $weatherData,
        ]);
    }

    public function update(Request $request, $forecast)
    {
        $model = $request->query('model');
        $data = $request->validate([
            'forecast_date' => 'sometimes|required|date',
            'predicted_revenue' => 'sometimes|required|numeric|min:0',
            'season' => 'nullable|string',
            'model_version' => 'nullable|string',
        ]);

        if ($model) {
            $class = $this->getModelClass($model);
            $record = $class::find($forecast);
            if (! $record) {
                return response()->json(['error' => 'Forecast not found'], 404);
            }
            $oldValues = $this->modelToArray($record, ['forecast_date', 'predicted_revenue', 'season', 'model_version']);
            $record->update($data);
            $this->logAudit('update', $class::getTable(), $record->id, $oldValues, $this->modelToArray($record, ['forecast_date', 'predicted_revenue', 'season', 'model_version']));
            return response()->json($record);
        }

        // Default: look up in revenue_forecasts_samira table
        $record = RevenueForecastSamira::find($forecast);
        if (! $record) {
            return response()->json(['error' => 'Forecast not found'], 404);
        }
        $oldValues = $this->modelToArray($record, ['forecast_date', 'predicted_revenue', 'season', 'model_version']);
        $record->update($data);
        $this->logAudit('update', 'revenue_forecasts_samira', $record->id, $oldValues, $this->modelToArray($record, ['forecast_date', 'predicted_revenue', 'season', 'model_version']));
        return response()->json($record);
    }

    public function destroy(Request $request, $forecast)
    {
        $model = $request->query('model');

        if ($model) {
            $class = $this->getModelClass($model);
            $record = $class::find($forecast);
            if (! $record) {
                return response()->json(['error' => 'Forecast not found'], 404);
            }
            $this->logAudit('delete', $class::getTable(), $record->id, $this->modelToArray($record, ['forecast_date', 'predicted_revenue', 'season', 'model_version']), null);
            $record->delete();
            return response()->noContent();
        }

        // Default: look up in revenue_forecasts_samira table
        $record = RevenueForecastSamira::find($forecast);
        if (! $record) {
            return response()->json(['error' => 'Forecast not found'], 404);
        }
        $this->logAudit('delete', 'revenue_forecasts_samira', $record->id, $this->modelToArray($record, ['forecast_date', 'predicted_revenue', 'season', 'model_version']), null);
        $record->delete();
        return response()->noContent();
    }

    public function generate(Request $request, WeatherService $weather)
    {
        $data = $request->validate([
            'forecast_date' => 'required|date',
            'predicted_revenue' => 'required|numeric|min:0',
            'season' => 'nullable|string',
            'model_version' => 'nullable|string',
        ]);

        if (empty($data['season'])) {
            $month = (int) date('n', strtotime($data['forecast_date']));
            $peakMonths = RevenueForecastSamira::computePeakMonths();
            $data['season'] = in_array($month, $peakMonths) ? 'Peak' : 'Off-Peak';
        }

        $forecast = RevenueForecastSamira::create($data);
        $this->logAudit('create', 'revenue_forecasts', $forecast->id, null, $this->modelToArray($forecast, ['forecast_date', 'predicted_revenue', 'season', 'model_version']));
        $weather->ensureWeatherForDates([$forecast->forecast_date->toDateString()]);
        $weatherData = WeatherData::where('weather_date', $forecast->forecast_date->toDateString())->first();

        return response()->json([
            'id' => $forecast->id,
            'forecast_date' => $forecast->forecast_date,
            'predicted_revenue' => $forecast->predicted_revenue,
            'season' => $forecast->season,
            'model_version' => $forecast->model_version,
            'weather' => $weatherData,
        ], 201);
    }

    public function runModel(Request $request, WeatherService $weather, ?string $model = null)
    {
        set_time_limit(0);
        ignore_user_abort(true);
        // Use route default if not provided in body
        if (! $model) {
            $model = $request->input('model');
        }

        $data = $request->validate([
            'model' => 'nullable|string|in:linear_regression,arima,sarima',
            // 'days' => 'nullable|integer|min:1|max:1000',
        ]);

        if (! $model) {
            return response()->json(['error' => 'Model is required'], 400);
        }

        // $days = $data['days'] ?? 30;
        $days = 730;
        if ($model === 'sarima' && ($historyEnd = DB::table('transaction_revenue')->max('report_date'))) {
            $days = max($days, (int) CarbonImmutable::parse($historyEnd)->diffInDays('2028-12-31'));
        }

        $pmumlUrl = rtrim(env('PMUML_URL', ''), '/');
        if (empty($pmumlUrl)) {
            Log::error('PMUML_URL not configured');
            return response()->json(['error' => 'PMUML_URL not configured'], 500);
        }

        // Map frontend model names to PMUML model names
        $pmuModel = match ($model) {
            'sarima' => 'samira',
            default => $model,
        };

        $url = $pmumlUrl.'/forecast?model='.urlencode($pmuModel).'&days='.urlencode($days).'&post_to_api=false';
        $payload = json_encode([]);
        Log::info('PMUML request starting', [
            'url' => $url,
            'payload' => $payload,
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => $model === 'sarima' ? 600 : 120,
        ]);

        // LOCAL RENDER
        if (app()->environment('local')) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        Log::info('PMUML response received', [
            'url' => $url,
            'http_code' => $httpCode,
            'response' => $response,
            'curl_error' => $curlError,
        ]);

        if ($httpCode !== 200 || ! $response) {
            return response()->json(['error' => 'PMUML request failed', 'details' => ['http_code' => $httpCode, 'curl_error' => $curlError, 'response' => $response]], 502);
        }

        $result = json_decode($response, true);
        if (! isset($result['forecasts']) || ! is_array($result['forecasts'])) {
            Log::error('Invalid PMUML response format', ['response' => $result]);
            return response()->json(['error' => 'Invalid PMUML response', 'details' => $result], 502);
        }

        $peakMonths = RevenueForecastSamira::computePeakMonths();
        $forecastClass = $this->getModelClass($model);
        $rows = [];
        foreach ($result['forecasts'] as $item) {
            $forecastDate = $item['date'] ?? null;
            $predicted = $item['predicted_revenue'] ?? null;

            if (! $forecastDate || $predicted === null) {
                continue;
            }

            $month = (int) date('n', strtotime($forecastDate));
            $season = in_array($month, $peakMonths) ? 'Peak' : 'Off-Peak';

            $rows[] = [
                'forecast_date' => $forecastDate,
                'predicted_revenue' => $predicted,
                'season' => $season,
                'model_version' => $model.'-v1.0',
            ];
        }

        if ($rows === []) {
            return response()->json(['error' => 'PMUML returned no usable forecasts'], 502);
        }

        $saved = DB::transaction(function () use ($forecastClass, $rows) {
            if ($forecastClass === RevenueForecastSamira::class) {
                $dates = array_column($rows, 'forecast_date');
                $workbookDates = $forecastClass::query()->whereIn('forecast_date', $dates)
                    ->where('model_version', RevenueForecastSamira::WORKBOOK_MODEL)
                    ->lockForUpdate()->pluck('forecast_date')->map(fn ($date) => $date->toDateString())->flip();
                $rows = array_filter($rows, fn ($row) => !$workbookDates->has($row['forecast_date']));
                $forecastClass::query()->whereIn('forecast_date', array_column($rows, 'forecast_date'))->delete();
            } else {
                $forecastClass::query()->delete();
            }

            return array_map(fn ($row) => $forecastClass::create($row)->only([
                'id', 'forecast_date', 'predicted_revenue', 'season', 'model_version',
            ]), array_values($rows));
        });

        $weather->ensureWeatherForDates(
            collect($saved)->pluck('forecast_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->toArray()
        );

        return response()->json([
            'model' => $model,
            'metrics' => $result['metrics'] ?? [],
            'saved_forecasts' => $saved,
        ], 201);
    }

    /**
     * Map model name to its dedicated forecast model class.
     */
    protected function getModelClass(string $model): string
    {
        return match ($model) {
            'amira', 'arima' => RevenueForecastAmira::class,
            'samira', 'sarima' => RevenueForecastSamira::class,
            'linear_regression' => RevenueForecastLinearRegression::class,
            default => RevenueForecastSamira::class,
        };
    }

    /**
     * List forecasts for a specific model.
     */
    public function byModel(string $model, WeatherService $weather)
    {
        $class = $this->getModelClass($model);
        $query = $class::orderBy('forecast_date');

        if (request()->has('page')) {
            $forecasts = $query->paginate(request('per_page', 10));
        } else {
            $forecasts = $query->get();
        }

        $dates = $forecasts->pluck('forecast_date')->map(fn ($d) => $d->toDateString())->unique();
        $weather->ensureWeatherForDates($dates->toArray());

        $weatherMap = WeatherData::whereIn('weather_date', $dates)
            ->get()
            ->keyBy('weather_date');

        if (request()->has('page')) {
            $forecasts->getCollection()->transform(fn ($f) => $this->toRow($f, $weatherMap));
            return response()->json($forecasts);
        }

        return response()->json(
            $forecasts->map(fn ($f) => $this->toRow($f, $weatherMap))
        );
    }
}
