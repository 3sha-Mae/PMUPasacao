<?php

namespace Tests\Feature;

use App\Models\FeeType;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
            'matched_days' => 4, 'change' => -50, 'percent_change' => -33.33,
            'first' => ['start' => '2026-11-01', 'through' => '2026-11-04', 'amount' => 150, 'fee_items' => 2],
            'second' => ['start' => '2026-12-01', 'through' => '2026-12-04', 'to_date' => true, 'amount' => 100],
            'sources' => [
                ['source' => 'Parking', 'first' => 50, 'second' => 0, 'change' => -50, 'first_fee_items' => 1, 'second_fee_items' => 0],
                ['source' => 'Entrance', 'first' => 100, 'second' => 100, 'change' => 0, 'first_fee_items' => 1, 'second_fee_items' => 1],
            ],
        ])->assertJsonPath('daily.first', [
            ['date' => '2026-11-01', 'source' => 'Entrance', 'amount' => 100],
            ['date' => '2026-11-04', 'source' => 'Parking', 'amount' => 50],
        ])->assertJsonPath('daily.second', [
            ['date' => '2026-12-01', 'source' => 'Entrance', 'amount' => 100],
        ]);
        $this->getJson($path.'?unit=week&first=2026-11-29&second=2026-12-02')->assertOk()->assertJson([
            'matched_days' => 5,
            'first' => ['start' => '2026-11-23', 'through' => '2026-11-27', 'amount' => 40],
            'second' => ['start' => '2026-11-30', 'through' => '2026-12-04', 'amount' => 160],
        ]);
        $this->getJson($path.'?unit=day&first=2026-12-03&second=2026-12-04')->assertOk()->assertJson([
            'first' => ['amount' => 0], 'second' => ['amount' => 0], 'change' => 0, 'percent_change' => null,
        ]);
        $this->getJson($path.'?unit=month&first=2026-10-01&second=2026-11-01')->assertOk()->assertJson([
            'matched_days' => null,
            'first' => ['through' => '2026-10-31', 'amount' => 400],
            'second' => ['through' => '2026-11-30', 'amount' => 1220],
        ]);
        $this->getJson($path.'?unit=week&first=2026-12-01&second=2026-12-04')->assertUnprocessable();
        $this->getJson($path.'?unit=day&first=2026-12-04&second=2026-12-05')->assertUnprocessable();

        $breakdown = '/v1/dashboard/revenue-breakdown?year=2026';
        $this->getJson($breakdown.'&month=10')->assertOk()->assertJsonCount(1)
            ->assertJsonFragment(['source' => 'Parking', 'amount' => 400, 'count' => 1]);
        $this->getJson($breakdown.'&month=12')->assertOk()
            ->assertJsonFragment(['source' => 'Entrance', 'amount' => 100, 'count' => 1]);
        $this->getJson($breakdown.'&month=7')->assertOk()->assertExactJson([]);
        $this->getJson($breakdown.'&month=13')->assertUnprocessable();
        $this->getJson($breakdown)->assertOk()->assertJsonCount(2)
            ->assertJsonFragment(['source' => 'Parking', 'amount' => 1850, 'count' => 4]);

        $this->travelBack();
    }

    public function test_2026_fee_breakdown_excludes_retired_sources_without_changing_actual_collections(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07T12:00:00+08:00'));
        $user = User::factory()->create();
        foreach (['view dashboard', 'view reports'] as $name) {
            $user->givePermissionTo(Permission::create(['name' => $name, 'guard_name' => 'web']));
        }
        $this->actingAs($user);
        $inspection = FeeType::create(['fee_name' => 'Inspection', 'base_rate' => 1]);
        $this->recordFee($user, $inspection, '2025-12-01', 70);
        $this->recordFee($user, $inspection, '2026-12-02', 60);

        DB::table('daily_collection_summaries')->insert([
            'collection_date' => '2026-12-01', 'amount' => 90, 'source' => 'test-workbook', 'worksheet_row' => 2,
        ]);
        foreach (['Parking' => 10, 'Regulatory' => 30, 'Cash Tickets (PPA)' => 50] as $source => $amount) {
            DB::table('daily_collection_fees')->insert([
                'collection_date' => '2026-12-01', 'fee_source' => $source, 'amount' => $amount,
            ]);
        }

        $breakdown = '/v1/dashboard/revenue-breakdown';
        $this->getJson($breakdown.'?year=2026')->assertOk()
            ->assertExactJson([['source' => 'Parking', 'amount' => 10, 'count' => 0]]);
        $this->getJson($breakdown.'?month=12')->assertOk()->assertJsonCount(2)
            ->assertJsonFragment(['source' => 'Wharfage', 'amount' => 70, 'count' => 1]);
        $this->getJson('/v1/dashboard/revenue-comparison?unit=day&first=2025-12-01&second=2026-12-01')
            ->assertOk()->assertJsonPath('first.amount', 70)->assertJsonPath('second.amount', 10);
        $this->getJson('/v1/revenue/summary?year=2026')->assertOk()->assertJsonPath('total_revenue', 150);
    }

    public function test_revenue_breakdown_relabels_only_historical_fee_sources_without_changing_amounts(): void
    {
        $user = User::factory()->create();
        foreach (['view dashboard', 'view reports'] as $name) {
            $user->givePermissionTo(Permission::create(['name' => $name, 'guard_name' => 'web']));
        }
        $this->actingAs($user);
        $entrance = FeeType::create(['fee_name' => 'Entrance', 'base_rate' => 1]);
        $inspection = FeeType::create(['fee_name' => 'Inspection', 'base_rate' => 1]);
        $cashTickets = FeeType::create(['fee_name' => 'Cash Tickets', 'base_rate' => 1]);
        $this->recordFee($user, $entrance, '2019-12-31', 40);
        $this->recordFee($user, $entrance, '2020-01-02', 500);
        $this->recordFee($user, $inspection, '2020-01-02', 100);
        $this->recordFee($user, $cashTickets, '2020-01-02', 75);
        $this->recordFee($user, $entrance, '2026-01-02', 250);

        $breakdown = '/v1/dashboard/revenue-breakdown';
        $this->getJson($breakdown.'?year=2020&month=1')->assertOk()->assertExactJson([
            ['source' => 'Entrance', 'amount' => 75, 'count' => 1],
            ['source' => 'Fish Unloading', 'amount' => 500, 'count' => 1],
            ['source' => 'Wharfage', 'amount' => 100, 'count' => 1],
        ]);
        $this->getJson('/v1/revenue/summary?year=2020&month=1')->assertOk()->assertJsonPath('total_revenue', 675);
        $this->getJson($breakdown.'?year=2026')->assertOk()
            ->assertExactJson([['source' => 'Entrance', 'amount' => 250, 'count' => 1]]);
        $this->getJson($breakdown.'?year=2019')->assertOk()
            ->assertExactJson([['source' => 'Entrance', 'amount' => 40, 'count' => 1]]);
        $this->getJson($breakdown.'?month=1')->assertOk()
            ->assertJsonFragment(['source' => 'Entrance', 'amount' => 325, 'count' => 2]);
    }

    public function test_service_recommendations_match_reported_days_until_month_close(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31T15:59:59Z'));
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::create(['name' => 'view dashboard', 'guard_name' => 'web']));
        $path = '/v1/dashboard/revenue-recommendations';
        $planningPath = '/v1/inventory/planning/service-recommendations';
        $this->actingAs($user)->getJson($path)->assertForbidden();
        $this->getJson($planningPath)->assertForbidden();
        $user->givePermissionTo(Permission::create(['name' => 'view reports', 'guard_name' => 'web']));
        $user->givePermissionTo(Permission::create(['name' => 'view inventory planning', 'guard_name' => 'web']));

        $entrance = FeeType::create(['fee_name' => 'Entrance', 'base_rate' => 1, 'unit' => 'entry']);
        $parking = FeeType::create(['fee_name' => 'Parking', 'base_rate' => 1, 'unit' => 'vehicle']);
        $rental = FeeType::create(['fee_name' => 'Rental', 'base_rate' => 1, 'unit' => 'unit']);
        $this->recordFee($user, $entrance, '2026-09-02', 900);
        $this->recordFee($user, $entrance, '2026-10-02', 100);
        $this->recordFee($user, $entrance, '2026-11-02', 200);
        $this->recordFee($user, $parking, '2026-10-20', 50);
        $this->recordFee($user, $parking, '2026-11-21', 100);
        $this->recordFee($user, $entrance, '2026-12-01', 60);
        $this->recordFee($user, $entrance, '2026-12-02', 999, 'pending');
        $this->recordFee($user, $parking, '2026-12-03', 75);
        $this->recordFee($user, $rental, '2026-12-03', 10);

        $this->getJson($path)->assertOk()
            ->assertJsonPath('period', 'December 2026')
            ->assertJsonPath('closed', false)
            ->assertJsonPath('through', '2026-12-03')
            ->assertJsonFragment(['service' => 'Entrance', 'revenue' => 60, 'baseline' => 150, 'status' => 'Improve'])
            ->assertJsonFragment(['service' => 'Parking', 'revenue' => 75, 'baseline' => 0, 'status' => 'Insufficient history']);
        $this->getJson($path.'?year=2027&month=1')->assertOk()
            ->assertJsonPath('closed', false)->assertJsonPath('services', []);

        $this->travelTo(CarbonImmutable::parse('2026-12-31T16:00:00Z'));
        $response = $this->getJson($planningPath)->assertOk()
            ->assertJsonPath('period', 'December 2026')
            ->assertJsonPath('closed', true)
            ->assertJsonPath('history_periods', ['October 2026', 'November 2026'])
            ->assertJsonCount(9, 'services')
            ->assertJsonFragment(['service' => 'Entrance', 'revenue' => 60, 'baseline' => 150, 'status' => 'Improve'])
            ->assertJsonFragment(['service' => 'Parking', 'revenue' => 75, 'baseline' => 75, 'status' => 'Maintain'])
            ->assertJsonFragment(['service' => 'Rental', 'revenue' => 10, 'baseline' => 0, 'status' => 'Insufficient history']);
        $this->assertSame(
            'Collect all applicable entry fees from visitors and vehicle operators. Record each payment.',
            collect($response->json('services'))->firstWhere('service', 'Entrance')['action'],
        );
        $this->assertTrue(collect($response->json('services'))->every(fn ($row) => filled($row['action'])));
        $this->getJson($path.'?year=2026&month=9')->assertOk()->assertJsonFragment([
            'service' => 'Parking', 'baseline' => null, 'status' => 'Insufficient history',
            'action' => 'Reconcile fee collections for the two comparison months.',
        ]);
        $this->travelBack();
    }

    private function recordFee(User $user, FeeType $fee, string $date, int $amount, string $status = 'completed'): void
    {
        $transaction = Transaction::create([
            'transaction_date' => $date, 'status' => $status, 'total_amount' => $amount, 'recorded_by' => $user->id,
        ]);
        $transaction->items()->create(['fee_type_id' => $fee->id, 'unit_price' => $amount, 'subtotal' => $amount]);
    }
}
