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
        $this->travelBack();
    }
}
