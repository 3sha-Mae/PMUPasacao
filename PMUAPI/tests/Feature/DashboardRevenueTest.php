<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DashboardRevenueTest extends TestCase
{
    use RefreshDatabase;

    public function test_revenue_uses_completed_transactions_and_manila_period_boundaries(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::create(['name' => 'view dashboard', 'guard_name' => 'web']));

        foreach ([
            ['2025-11-30', 'completed', 50],
            ['2025-12-30', 'completed', 100],
            ['2025-12-31', 'completed', 200],
            ['2026-01-01', 'completed', 300],
            ['2026-01-01', 'pending', 400],
            ['2026-01-01', 'cancelled', 500],
            ['2026-02-01', 'completed', 600],
        ] as [$date, $status, $amount]) {
            Transaction::create([
                'transaction_date' => $date,
                'status' => $status,
                'total_amount' => $amount,
                'recorded_by' => $user->id,
            ]);
        }

        $this->actingAs($user);
        foreach ([
            ['2025-12-31T15:59:00Z', '2025-12-31T23:59:00+08:00', 200, 300, 350, 1],
            ['2025-12-31T16:00:00Z', '2026-01-01T00:00:00+08:00', 300, 300, 300, 3],
            ['2026-01-31T16:00:00Z', '2026-02-01T00:00:00+08:00', 600, 600, 900, 1],
            ['2026-02-01T16:00:00Z', '2026-02-02T00:00:00+08:00', 0, 600, 900, 0],
        ] as [$utc, $manila, $daily, $monthly, $yearly, $transactions]) {
            $this->travelTo(CarbonImmutable::parse($utc));
            $this->getJson('/v1/dashboard')->assertOk()->assertJson([
                'today_revenue' => $daily,
                'monthly_revenue' => $monthly,
                'yearly_revenue' => $yearly,
                'revenue_as_of' => $manila,
                'transactions_today' => $transactions,
            ]);
        }
        $this->travelBack();
    }
}
