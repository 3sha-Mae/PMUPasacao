<?php

namespace App\Console\Commands;

use App\Models\RevenueForecastSamira;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

class BackfillSarimaForecast extends Command
{
    protected $signature = 'forecast:backfill-sarima
        {year : Calendar year to check}
        {--python=python : Path to Python with PMUML dependencies installed}
        {--include-current : Include missing dates in the in-progress month}
        {--export= : Write the model input to a JSON file}
        {--import= : Validate results from a local Python run}
        {--apply : Save missing dates in the configured database}';

    protected $description = 'Calculate retrospective SARIMA estimates for missing dates in completed months';

    public function handle(): int
    {
        $year = filter_var($this->argument('year'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1901, 'max_range' => CarbonImmutable::today('Asia/Manila')->year],
        ]);
        if ($year === false || $year === 1970) {
            $this->error('Enter a past or current calendar year with valid dates.');

            return self::FAILURE;
        }

        if ($this->option('export') && ($this->option('import') || $this->option('apply'))) {
            $this->error('Use --export on its own.');

            return self::FAILURE;
        }

        $today = CarbonImmutable::today('Asia/Manila');
        $yearStart = CarbonImmutable::createMidnightDate($year, 1, 1, 'Asia/Manila');
        $boundary = $this->option('include-current') ? $today->startOfMonth()->addMonth() : $today->startOfMonth();
        $stop = $yearStart->addYear()->min($boundary);
        $stored = RevenueForecastSamira::query()
            ->where('forecast_date', '>=', $yearStart->toDateString())
            ->where('forecast_date', '<', $stop->toDateString())
            ->pluck('forecast_date')->map(fn ($date) => $date->toDateString())->flip();

        $missing = [];
        for ($date = $yearStart; $date->lt($stop); $date = $date->addDay()) {
            if (!$stored->has($date->toDateString())) {
                $missing[$date->month][] = $date->toDateString();
            }
        }
        if ($import = $this->option('import')) {
            if ($missing === []) {
                $this->info('Every selected month already has daily forecasts.');

                return self::SUCCESS;
            }
            $raw = file_get_contents($import);
            $result = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } else {
            $input = $this->buildInput($yearStart, $missing);
            if ($export = $this->option('export')) {
                if (file_put_contents($export, $input, LOCK_EX) === false) {
                    $this->error('Could not write the forecast input.');

                    return self::FAILURE;
                }
                $this->info('Saved forecast input for '.count($missing).' months.');

                return self::SUCCESS;
            }
            if ($missing === []) {
                $this->info('Every selected month already has daily forecasts.');

                return self::SUCCESS;
            }
            $ml = dirname(base_path()).DIRECTORY_SEPARATOR.'PMUML';
            $process = new Process([$this->option('python'), 'scripts/backfill_sarima.py'], $ml);
            $process->setTimeout(600);
            $process->setInput($input);
            $process->mustRun();

            $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        }
        $unavailable = $result['insufficient_months'];
        $expected = collect($missing)->except($unavailable)->flatten()->sort()->values()->all();
        $byDate = collect($result['estimates'])->keyBy('date');
        if ($byDate->keys()->sort()->values()->all() !== $expected
            || $byDate->count() !== count($result['estimates'])
            || $byDate->contains(fn ($row) => !is_numeric($row['predicted_revenue'])
                || !is_finite((float) $row['predicted_revenue'])
                || $row['predicted_revenue'] < 0 || $row['predicted_revenue'] > 9999999999.99)) {
            $this->error('The model output did not match the requested dates and valid revenue range.');

            return self::FAILURE;
        }

        foreach ($unavailable as $month) {
            $this->warn(sprintf('%04d-%02d has insufficient historical revenue.', $year, $month));
        }

        if (!$this->option('apply')) {
            $this->info($byDate->count().' daily estimates are ready. Run with --apply to save them.');

            return self::SUCCESS;
        }

        $saved = DB::transaction(function () use ($byDate) {
            $count = 0;
            foreach ($byDate as $date => $row) {
                $forecast = RevenueForecastSamira::firstOrCreate(['forecast_date' => $date], [
                    'predicted_revenue' => $row['predicted_revenue'],
                    'model_version' => RevenueForecastSamira::RETROSPECTIVE_MODEL,
                ]);
                $count += (int) $forecast->wasRecentlyCreated;
            }

            return $count;
        });
        $this->info("Saved {$saved} daily retrospective estimates.");

        return self::SUCCESS;
    }

    private function buildInput(CarbonImmutable $yearStart, array $missing): string
    {
        $history = [];
        if ($missing !== []) {
            $firstMonth = $yearStart->addMonths(array_key_first($missing) - 1);
            $lastMonth = $yearStart->addMonths(array_key_last($missing) - 1);
            $history = DB::table('transaction_revenue')
                ->where('report_date', '>=', $firstMonth->subDays(365)->toDateString())
                ->where('report_date', '<', $lastMonth->toDateString())
                ->where('report_date', '<>', '1970-01-01')
                ->whereNotNull('revenue_target')
                ->orderBy('report_date')
                ->get(['report_date', 'revenue_target']);
        }

        return json_encode([
            'year' => $yearStart->year, 'missing' => (object) $missing, 'history' => $history,
        ], JSON_THROW_ON_ERROR);
    }
}
