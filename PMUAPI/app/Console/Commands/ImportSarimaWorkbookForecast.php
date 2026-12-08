<?php

namespace App\Console\Commands;

use App\Models\RevenueForecastSamira;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ImportSarimaWorkbookForecast extends Command
{
    protected $signature = 'forecast:import-sarima-workbook
        {file : JSON with a source and one or more calendar years of forecast rows}
        {--backup= : Private path for the previous forecast records}
        {--apply : Replace the covered year forecasts with the validated workbook data}';

    protected $description = 'Use validated workbook SARIMA projections for complete calendar years';

    public function handle(): int
    {
        $file = $this->argument('file');
        if (!is_readable($file)) {
            $this->error('The workbook data file could not be read.');

            return self::FAILURE;
        }

        $input = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $data = [
            'source' => $input['source'] ?? null,
            'years' => $input['years'] ?? [$input],
        ];
        $validation = Validator::make($data, [
            'source' => 'required|string|max:180',
            'years' => 'required|array|min:1',
            'years.*.year' => 'required|integer|between:1901,9998|distinct',
            'years.*.forecasts' => 'required|array|between:365,366',
            'years.*.forecasts.*.date' => 'required|date_format:Y-m-d|distinct',
            'years.*.forecasts.*.predicted_revenue' => 'required|numeric|decimal:0,2|between:0,9999999999.99',
        ]);
        if ($validation->fails()) {
            $this->error($validation->errors()->first());

            return self::FAILURE;
        }

        $periods = [];
        $rows = [];
        foreach ($data['years'] as $period) {
            $year = (int) $period['year'];
            $first = CarbonImmutable::createMidnightDate($year, 1, 1);
            $end = $first->addYear();
            $dates = array_column($period['forecasts'], 'date');
            sort($dates);
            if (count($dates) !== (int) $first->diffInDays($end)
                || $dates[0] !== $first->toDateString()
                || $dates[array_key_last($dates)] !== $end->subDay()->toDateString()) {
                $this->error("The workbook must cover every date of {$year} exactly once.");

                return self::FAILURE;
            }
            $periods[] = [$dates[0], $dates[array_key_last($dates)]];
            array_push($rows, ...$period['forecasts']);
        }

        $this->info(count($rows)." forecast days validated from {$data['source']}.");
        if (!$this->option('apply')) {
            return self::SUCCESS;
        }

        $backup = $this->option('backup');
        if (!$backup) {
            $this->error('Specify a private --backup path before applying the workbook forecast.');

            return self::FAILURE;
        }

        $workbookQuery = RevenueForecastSamira::query()->where(function ($query) use ($periods) {
            foreach ($periods as $bounds) {
                $query->orWhereBetween('forecast_date', $bounds);
            }
        })->orderBy('forecast_date');

        $changed = DB::transaction(function () use ($rows, $backup, $workbookQuery) {
            $previous = $workbookQuery->lockForUpdate()->get();
            $stored = $previous->keyBy(fn ($row) => $row->forecast_date->toDateString());
            $updatedAt = now();
            $changes = collect($rows)->reject(function ($row) use ($stored) {
                $existing = $stored->get($row['date']);

                return $existing?->model_version === RevenueForecastSamira::WORKBOOK_MODEL
                    && $existing->predicted_revenue === number_format((float) $row['predicted_revenue'], 2, '.', '');
            })->map(fn ($row) => [
                'forecast_date' => $row['date'],
                'predicted_revenue' => $row['predicted_revenue'],
                'model_version' => RevenueForecastSamira::WORKBOOK_MODEL,
                'created_at' => $updatedAt,
                'updated_at' => $updatedAt,
            ])->values();

            if ($changes->isEmpty()) {
                return 0;
            }

            $snapshot = $previous->toJson(JSON_THROW_ON_ERROR);
            if (file_exists($backup)) {
                if (file_get_contents($backup) !== $snapshot) {
                    throw new \RuntimeException('The requested backup file already contains a different forecast snapshot.');
                }
            } else {
                $handle = fopen($backup, 'x');
                if (!$handle) {
                    throw new \RuntimeException('Could not create the private forecast backup.');
                }
                try {
                    if (fwrite($handle, $snapshot) !== strlen($snapshot)) {
                        throw new \RuntimeException('Could not write the complete forecast backup.');
                    }
                } finally {
                    fclose($handle);
                }
            }

            foreach ($changes->chunk(200) as $chunk) {
                RevenueForecastSamira::query()->upsert(
                    $chunk->all(), ['forecast_date'], ['predicted_revenue', 'model_version', 'updated_at']
                );
            }

            return $changes->count();
        }, 3);

        $this->info("Saved {$changed} workbook forecast dates.");

        return self::SUCCESS;
    }
}
