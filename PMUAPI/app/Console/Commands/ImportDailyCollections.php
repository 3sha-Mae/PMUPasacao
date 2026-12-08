<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ImportDailyCollections extends Command
{
    protected $signature = 'collections:import {file : Validated collection JSON} {--apply : Save reconciled collection summaries}';

    protected $description = 'Validate and import dated actual collection totals without writing receipt records';

    public function handle(): int
    {
        $path = $this->argument('file');
        if (!is_readable($path)) {
            $this->error('Could not read the collection file.');

            return self::FAILURE;
        }
        $data = Validator::make(json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), [
            'source' => 'required|string|max:180',
            'days' => 'required|array|min:1',
            'days.*.date' => 'required|date_format:Y-m-d|distinct|before_or_equal:'.CarbonImmutable::today('Asia/Manila')->toDateString(),
            'days.*.worksheet_row' => 'required|integer|between:1,65535',
            'days.*.total' => 'required|numeric|decimal:0,2|between:0,9999999999.99',
            'days.*.fees' => 'present|array',
            'days.*.fees.*' => 'required|numeric|decimal:0,2|between:0,9999999999.99',
        ])->validate();

        $days = [];
        $fees = [];
        foreach ($data['days'] as $day) {
            $cents = (int) round((float) $day['total'] * 100);
            $sum = 0;
            foreach ($day['fees'] as $name => $amount) {
                if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 80) {
                    throw ValidationException::withMessages(['fees' => 'Invalid fee name in '.$day['date']]);
                }
                $sum += (int) round((float) $amount * 100);
                $fees[] = ['collection_date' => $day['date'], 'fee_source' => $name, 'amount' => $amount];
            }
            if ($sum !== $cents) {
                throw ValidationException::withMessages(['total' => 'Fees do not reconcile on '.$day['date']]);
            }
            $days[] = [
                'collection_date' => $day['date'], 'amount' => $day['total'],
                'source' => $data['source'], 'worksheet_row' => $day['worksheet_row'],
            ];
        }

        $this->info(count($days).' collection days validated. Total PHP '.number_format(array_sum(array_column($days, 'amount')), 2));
        if (!$this->option('apply')) {
            return self::SUCCESS;
        }
        DB::transaction(function () use ($days, $fees) {
            foreach (array_chunk($days, 150) as $chunk) {
                DB::table('daily_collection_summaries')->upsert($chunk, ['collection_date'], ['amount', 'source', 'worksheet_row']);
                DB::table('daily_collection_fees')->whereIn('collection_date', array_column($chunk, 'collection_date'))->delete();
            }
            foreach (array_chunk($fees, 200) as $chunk) {
                DB::table('daily_collection_fees')->insert($chunk);
            }
        }, 3);

        $this->info('Collection summaries saved.');

        return self::SUCCESS;
    }
}
