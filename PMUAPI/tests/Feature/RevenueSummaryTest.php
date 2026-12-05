<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\RevenueForecastSamira;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RevenueSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_retraining_keeps_existing_forecasts(): void
    {
        $forecast = RevenueForecastSamira::create([
            'forecast_date' => '2027-01-01',
            'predicted_revenue' => 100,
            'model_version' => 'sarima-test',
        ]);
        $previousEnv = $_ENV['PMUML_URL'] ?? null;
        $previousServer = $_SERVER['PMUML_URL'] ?? null;
        $_ENV['PMUML_URL'] = $_SERVER['PMUML_URL'] = 'http://127.0.0.1:1';
        try {
            $this->actingAs(User::factory()->create())
                ->postJson('/v1/forecasts/train/sarima')
                ->assertStatus(502);
        } finally {
            if ($previousEnv === null) {
                unset($_ENV['PMUML_URL']);
            } else {
                $_ENV['PMUML_URL'] = $previousEnv;
            }
            if ($previousServer === null) {
                unset($_SERVER['PMUML_URL']);
            } else {
                $_SERVER['PMUML_URL'] = $previousServer;
            }
        }

        $this->assertDatabaseHas('revenue_forecasts_samira', ['id' => $forecast->id]);
    }

    public function test_summary_counts_completed_transactions_and_requires_confirmed_expenses(): void
    {
        $manager = User::factory()->create();
        $viewer = User::factory()->create();
        $staff = User::factory()->create();
        $view = Permission::create(['name' => 'view reports', 'guard_name' => 'web']);
        $edit = Permission::create(['name' => 'edit settings', 'guard_name' => 'web']);
        $manager->givePermissionTo($view, $edit);
        $viewer->givePermissionTo($view);
        foreach ([
            ['2025-06-01', 'completed', 1750],
            ['2025-06-02', 'completed', 250],
            ['2025-06-03', 'pending', 400],
            ['2025-06-04', 'cancelled', 500],
            ['2025-07-01', 'completed', 300],
        ] as [$date, $status, $amount]) {
            Transaction::create([
                'transaction_date' => $date,
                'status' => $status,
                'total_amount' => $amount,
                'recorded_by' => $manager->id,
            ]);
        }

        $summary = '/v1/revenue/summary?year=2025&month=6';
        $expense = '/v1/revenue/expenses';
        $values = ['year' => 2025, 'month' => 6, 'amount' => 750.25];
        $this->getJson($summary)->assertUnauthorized();
        $this->actingAs($staff)->getJson($summary)->assertForbidden();
        $this->actingAs($viewer)->putJson($expense, $values)->assertForbidden();
        $this->getJson($summary)->assertOk()->assertJson([
            'total_revenue' => 2000, 'transactions' => 2, 'money_out' => null, 'profit' => null,
        ]);
        $this->actingAs($manager)->putJson($expense, [...$values, 'amount' => -1])->assertUnprocessable();
        $this->putJson($expense, $values)->assertNoContent();
        $this->getJson($summary)->assertOk()->assertJson([
            'total_revenue' => 2000, 'transactions' => 2, 'money_out' => 750.25, 'profit' => 1249.75,
        ]);
        $this->getJson('/v1/revenue/summary?year=2025')->assertOk()->assertJsonCount(12, 'monthly')
            ->assertJson(['total_revenue' => 2300, 'transactions' => 3, 'profit' => null]);
        $this->putJson($expense, [...$values, 'amount' => 0])->assertNoContent();
        $this->getJson($summary)->assertOk()->assertJson(['money_out' => 0, 'profit' => 2000]);
        $this->assertDatabaseCount('monthly_operating_expenses', 1);
    }
}
