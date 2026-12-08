<?php

namespace Tests\Feature;

use App\Models\RevenueForecastSamira;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PlanningRevenueTest extends TestCase
{
    use RefreshDatabase;

    public function test_planning_compares_elapsed_dates_and_distinguishes_partial_and_future_periods(): void
    {
        $planner = User::factory()->create();
        $planner->givePermissionTo(Permission::create(['name' => 'view inventory planning', 'guard_name' => 'web']));
        $this->actingAs($planner);

        foreach ([
            ['2026-12-01', 'completed', 150],
            ['2026-12-02', 'completed', 100],
            ['2026-12-02', 'cancelled', 500],
            ['2026-12-03', 'completed', 300],
            ['2026-11-30', 'completed', 75],
        ] as [$date, $status, $amount]) {
            Transaction::create([
                'transaction_date' => $date,
                'status' => $status,
                'total_amount' => $amount,
                'recorded_by' => $planner->id,
            ]);
        }

        $this->travelTo(CarbonImmutable::parse('2026-11-29T12:00:00Z'));
        foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2027-01-01'] as $date) {
            RevenueForecastSamira::create(['forecast_date' => $date, 'predicted_revenue' => 100]);
        }
        RevenueForecastSamira::create(['forecast_date' => '2026-11-30', 'predicted_revenue' => 90]);
        $this->travelTo(CarbonImmutable::parse('2026-12-01T16:00:00Z'));

        $path = '/v1/inventory/planning/revenue';
        $this->getJson($path.'?year=2026&month=12')->assertOk()->assertJson([
            'status' => 'current', 'actual_through' => '2026-12-02',
            'actual_revenue' => 250, 'projected_revenue' => 300, 'forecast_days' => 3,
            'period_days' => 31, 'comparison_forecast' => 200, 'variance' => 50, 'variance_percent' => 25,
        ]);
        $this->getJson($path.'?year=2027&month=1')->assertOk()->assertJson([
            'status' => 'future', 'actual_revenue' => null, 'projected_revenue' => 100, 'variance' => null,
        ]);
        $this->getJson($path.'?year=2026&month=11')->assertOk()->assertJson([
            'status' => 'past', 'actual_revenue' => 75, 'projected_revenue' => null, 'forecast_days' => 0,
        ]);
        $this->getJson($path.'?year=2026')->assertOk()->assertJson([
            'actual_revenue' => 325, 'projected_revenue' => 390, 'period_days' => 365, 'variance' => null,
        ]);
        $this->getJson($path.'?year=2026&month=13')->assertUnprocessable();
        $this->getJson('/v1/inventory/planning/view')->assertOk()->assertJsonPath('forecast_by_month.2026-12.revenue', 300);
        $forecastPath = '/v1/forecasts/revenue-comparison?year=2026&month=12';
        $this->getJson($forecastPath)->assertForbidden();
        $reader = User::factory()->create();
        $reader->givePermissionTo(Permission::create(['name' => 'view reports', 'guard_name' => 'web']));
        $this->actingAs($reader)->getJson($forecastPath)->assertOk()->assertJson([
            'actual_years' => [2026], 'actual_revenue' => 250, 'projected_revenue' => 300,
            'variance' => 50, 'revenue_gap' => null,
        ]);
        $this->getJson('/v1/forecasts/revenue-comparison?year=2026&month=11')->assertOk()->assertJson([
            'status' => 'past', 'actual_revenue' => 75, 'projected_revenue' => 90,
            'forecast_days' => 1, 'forecast_from' => '2026-11-30', 'revenue_gap' => null,
        ]);
        $this->getJson('/v1/forecasts/revenue-comparison?year=2026&month=10')->assertOk()->assertJson([
            'actual_revenue' => null, 'projected_revenue' => null, 'insufficient_history' => true,
        ]);

        RevenueForecastSamira::query()->forceCreate([
            'forecast_date' => '2026-11-29', 'predicted_revenue' => 40,
            'model_version' => RevenueForecastSamira::RETROSPECTIVE_MODEL,
            'created_at' => '2026-10-31', 'updated_at' => '2026-10-31',
        ]);
        $this->getJson('/v1/forecasts/revenue-comparison?year=2026&month=11')->assertOk()->assertJson([
            'actual_revenue' => 75, 'projected_revenue' => 130, 'forecast_days' => 2,
            'retrospective_days' => 1, 'comparison_forecast_days' => 0, 'revenue_gap' => null,
        ]);

        for ($day = 4; $day <= 31; $day++) {
            RevenueForecastSamira::create([
                'forecast_date' => sprintf('2026-12-%02d', $day), 'predicted_revenue' => 100,
            ]);
        }
        $this->getJson($forecastPath)->assertOk()->assertJson([
            'forecast_days' => 31, 'projected_revenue' => 3100, 'revenue_gap' => 2850,
        ]);
        $this->getJson($path.'?year=2026&month=12')->assertForbidden();
        $this->travelBack();
    }

    public function test_retrospective_forecast_can_round_trip_a_hosted_release_file(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-12T02:00:00Z'));
        RevenueForecastSamira::create(['forecast_date' => '2026-01-01', 'predicted_revenue' => 123]);

        $inputPath = tempnam(sys_get_temp_dir(), 'pmu-sarima-in');
        $outputPath = tempnam(sys_get_temp_dir(), 'pmu-sarima-out');
        try {
            $this->artisan('forecast:backfill-sarima', [
                'year' => 2026, '--include-current' => true, '--export' => $inputPath,
            ])->assertSuccessful();
            $input = json_decode(file_get_contents($inputPath), true, 512, JSON_THROW_ON_ERROR);
            $this->assertCount(30, $input['missing'][1]);
            $this->assertSame('2026-01-02', $input['missing'][1][0]);
            $this->assertSame('2026-01-31', $input['missing'][1][29]);
            $this->assertDatabaseCount('revenue_forecasts_samira', 1);

            $results = array_map(fn ($date) => ['date' => $date, 'predicted_revenue' => 50], $input['missing'][1]);
            file_put_contents($outputPath, json_encode([
                'estimates' => array_slice($results, 1), 'insufficient_months' => [],
            ], JSON_THROW_ON_ERROR));
            $this->artisan('forecast:backfill-sarima', [
                'year' => 2026, '--include-current' => true, '--import' => $outputPath, '--apply' => true,
            ])->assertFailed();
            $this->assertDatabaseCount('revenue_forecasts_samira', 1);

            file_put_contents($outputPath, json_encode([
                'estimates' => $results, 'insufficient_months' => [],
            ], JSON_THROW_ON_ERROR));
            $this->artisan('forecast:backfill-sarima', [
                'year' => 2026, '--include-current' => true, '--import' => $outputPath, '--apply' => true,
            ])->assertSuccessful();
            $this->assertDatabaseCount('revenue_forecasts_samira', 31);
            $original = RevenueForecastSamira::query()->whereDate('forecast_date', '2026-01-01')->sole();
            $this->assertSame('123.00', $original->predicted_revenue);
            $this->assertNull($original->model_version);
            $backfilled = RevenueForecastSamira::query()->whereDate('forecast_date', '2026-01-31')->sole();
            $this->assertSame('50.00', $backfilled->predicted_revenue);
            $this->assertSame(RevenueForecastSamira::RETROSPECTIVE_MODEL, $backfilled->model_version);
        } finally {
            unlink($inputPath);
            unlink($outputPath);
            $this->travelBack();
        }
    }
}
