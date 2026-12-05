<?php

namespace Tests\Feature;

use App\Models\FeeType;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RevenueComparisonTest extends TestCase
{
    use RefreshDatabase;

    public function test_period_comparison_matches_day_counts_and_reconciles_fee_sources(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03T16:30:00Z'));
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::create(['name' => 'view dashboard', 'guard_name' => 'web']));
        $path = '/v1/dashboard/revenue-comparison';
        $monthQuery = '?unit=month&first=2026-11-21&second=2026-12-01';
        $this->getJson($path.$monthQuery)->assertUnauthorized();
        $this->actingAs($user)->getJson($path.$monthQuery)->assertForbidden();
        $user->givePermissionTo(Permission::create(['name' => 'view reports', 'guard_name' => 'web']));

        $entrance = FeeType::create(['fee_name' => 'Entrance', 'base_rate' => 1, 'unit' => 'entry']);
        $parking = FeeType::create(['fee_name' => 'Parking', 'base_rate' => 1, 'unit' => 'vehicle']);
        foreach ([
            ['2026-10-01', 400, $parking, 'completed'],
            ['2026-11-01', 100, $entrance, 'completed'],
            ['2026-11-04', 50, $parking, 'completed'],
            ['2026-11-05', 900, $parking, 'completed'],
            ['2026-11-27', 40, $entrance, 'completed'],
            ['2026-11-28', 70, $entrance, 'completed'],
            ['2026-11-30', 60, $entrance, 'completed'],
            ['2026-12-01', 100, $entrance, 'completed'],
            ['2026-12-04', 200, $entrance, 'pending'],
            ['2026-12-05', 500, $parking, 'completed'],
        ] as [$date, $amount, $fee, $status]) {
            $transaction = Transaction::create([
                'transaction_date' => $date, 'status' => $status, 'total_amount' => $amount, 'recorded_by' => $user->id,
            ]);
            $transaction->items()->create(['fee_type_id' => $fee->id, 'unit_price' => $amount, 'subtotal' => $amount]);
        }

        $this->getJson($path.$monthQuery)->assertOk()->assertJson([
            'matched_days' => 4, 'change' => 150, 'percent_change' => 100,
            'first' => ['start' => '2026-11-01', 'through' => '2026-11-04', 'amount' => 150, 'fee_items' => 2],
            'second' => ['start' => '2026-12-01', 'through' => '2026-12-04', 'to_date' => true, 'amount' => 300],
            'sources' => [
                ['source' => 'Entrance', 'first' => 100, 'second' => 300, 'change' => 200, 'first_fee_items' => 1, 'second_fee_items' => 2],
                ['source' => 'Parking', 'first' => 50, 'second' => 0, 'change' => -50, 'first_fee_items' => 1, 'second_fee_items' => 0],
            ],
        ])->assertJsonPath('daily.first', [
            ['date' => '2026-11-01', 'source' => 'Entrance', 'amount' => 100],
            ['date' => '2026-11-04', 'source' => 'Parking', 'amount' => 50],
        ])->assertJsonPath('daily.second', [
            ['date' => '2026-12-01', 'source' => 'Entrance', 'amount' => 100],
            ['date' => '2026-12-04', 'source' => 'Entrance', 'amount' => 200],
        ]);
        $this->getJson($path.'?unit=week&first=2026-11-29&second=2026-12-02')->assertOk()->assertJson([
            'matched_days' => 5,
            'first' => ['start' => '2026-11-23', 'through' => '2026-11-27', 'amount' => 40],
            'second' => ['start' => '2026-11-30', 'through' => '2026-12-04', 'amount' => 360],
        ]);
        $this->getJson($path.'?unit=day&first=2026-12-03&second=2026-12-04')->assertOk()->assertJson([
            'first' => ['amount' => 0], 'second' => ['amount' => 200], 'change' => 200, 'percent_change' => null,
        ]);
        $this->getJson($path.'?unit=month&first=2026-10-01&second=2026-11-01')->assertOk()->assertJson([
            'matched_days' => null,
            'first' => ['through' => '2026-10-31', 'amount' => 400],
            'second' => ['through' => '2026-11-30', 'amount' => 1220],
        ]);
        $this->getJson($path.'?unit=week&first=2026-12-01&second=2026-12-04')->assertUnprocessable();
        $this->getJson($path.'?unit=day&first=2026-12-04&second=2026-12-05')->assertUnprocessable();
        $this->travelBack();
    }
}
