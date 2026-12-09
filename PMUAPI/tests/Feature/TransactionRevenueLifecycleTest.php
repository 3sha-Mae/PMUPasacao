<?php

namespace Tests\Feature;

use App\Models\FeeType;
use App\Models\RevenueHistory;
use App\Models\Transaction;
use App\Models\TransactionRevenue;
use App\Models\User;
use App\Services\WeatherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TransactionRevenueLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_recent_transactions_include_a_new_receipt_when_recording_times_match(): void
    {
        $this->freezeSecond();
        $user = $this->signIn();
        $user->givePermissionTo(Permission::create(['name' => 'view transactions', 'guard_name' => 'web']));
        $this->mock(WeatherService::class)->shouldReceive('fetchForDate')->once();

        $receipt = [
            'transaction_date' => '2025-03-10',
            'status' => 'pending',
            'recorded_by' => $user->id,
            'total_amount' => 0,
        ];
        foreach (range(1234501, 1234505) as $number) {
            Transaction::create([...$receipt, 'or_number' => (string) $number]);
        }

        $newId = $this->postJson('/v1/transactions', [
            'transaction_date' => '2025-03-01',
            'or_number' => '1234506',
            'status' => 'pending',
        ])->assertCreated()->json('data.id');

        $this->getJson('/v1/transactions?page=1&per_page=5')->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.id', $newId)
            ->assertJsonPath('data.0.status', 'pending');
    }

    public function test_only_completed_receipts_contribute_to_daily_revenue_and_reports(): void
    {
        $this->signIn();
        $fee = FeeType::create(['fee_name' => 'Audit service', 'base_rate' => 250]);
        $first = '2025-03-10';
        $second = '2025-03-11';
        $item = ['fee_type_id' => $fee->id, 'quantity' => 2];

        $pending = [
            'transaction_date' => $first,
            'or_number' => '1234501',
            'status' => 'pending',
            'items' => [$item],
        ];
        $id = $this->postJson('/v1/transactions', $pending)->assertCreated()->json('data.id');
        $this->postJson('/v1/transactions', $pending)->assertUnprocessable();
        $this->assertDatabaseMissing('revenue_histories', ['revenue_date' => $first]);
        $this->assertDatabaseMissing('transaction_revenue', ['report_date' => $first]);
        $this->getJson("/v1/reports/daily?date=$first")->assertOk()
            ->assertJson(['total' => 0, 'count' => 0])->assertJsonCount(1, 'transactions');

        $this->putJson("/v1/transactions/$id", ['status' => 'completed'])->assertOk();
        $this->putJson("/v1/transactions/$id", ['status' => 'completed'])->assertOk();
        $this->assertDailyRevenue($first, 500, 1);

        $secondId = $this->postJson('/v1/transactions', [
            ...$pending, 'or_number' => '1234502', 'status' => 'completed',
        ])->assertCreated()->json('data.id');
        $this->assertDailyRevenue($first, 1000, 2);

        $this->putJson("/v1/transactions/$id", ['items' => [[...$item, 'quantity' => 3]]])->assertOk();
        $this->assertDailyRevenue($first, 1250, 2);

        $this->putJson("/v1/transactions/$id", ['transaction_date' => $second])->assertOk();
        $this->assertDailyRevenue($first, 500, 1);
        $this->assertDailyRevenue($second, 750, 1);
        $this->assertDatabaseHas('transaction_revenue_features', [
            'report_date' => $second, 'revenue_lag_1d' => 500, 'revenue_rolling_7d_mean' => 625,
        ]);

        $this->putJson("/v1/transactions/$secondId", ['status' => 'cancelled'])->assertOk();
        $this->assertDailyRevenue($first, 0, 0);
        $this->assertDatabaseHas('transaction_revenue_features', [
            'report_date' => $second, 'revenue_lag_1d' => 0, 'revenue_rolling_7d_mean' => 375,
        ]);
        $this->getJson('/v1/revenue/summary?year=2025&month=3')->assertOk()
            ->assertJson(['total_revenue' => 750, 'transactions' => 1]);
        $this->getJson('/v1/reports/monthly?month=2025-03')->assertOk()
            ->assertJson(['total_revenue' => 750, 'total_transactions' => 1]);
        $this->getJson('/v1/reports/annual?year=2025')->assertOk()
            ->assertJson(['total_revenue' => 750, 'total_transactions' => 1]);
        $csv = $this->get("/v1/reports/daily/excel?date=$first")->assertOk()->streamedContent();
        $this->assertStringContainsString("\nTotal,,,0\n", $csv);
        $this->assertFeeExportTotals($first, []);
        $this->assertFeeExportTotals($second, [['Audit service', 750, 1]]);
        $this->getJson("/v1/reports/transaction?type=daily&date=$first")->assertOk()
            ->assertJson(['grand_total' => 0, 'count' => 0]);

        $this->deleteJson("/v1/transactions/$id")->assertNoContent();
        $this->assertDailyRevenue($second, 0, 0);
        $this->deleteJson("/v1/transactions/$secondId")->assertNoContent();
        $this->assertDailyRevenue($first, 0, 0);
    }

    public function test_retired_fee_types_are_hidden_and_existing_receipt_items_are_preserved(): void
    {
        $user = $this->signIn();
        $user->givePermissionTo(Permission::create(['name' => 'view transactions', 'guard_name' => 'web']));
        $parking = FeeType::create(['fee_name' => 'Parking', 'base_rate' => 50]);
        $retired = collect([' Inspection ', 'Regulatory', 'Cash Tickets'])->map(
            fn ($name) => FeeType::create(['fee_name' => $name, 'base_rate' => 125])
        );
        $this->getJson('/v1/dropdowns/fee-types')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $parking->id);

        $user->givePermissionTo(Permission::create(['name' => 'view fee types', 'guard_name' => 'web']));
        $this->getJson('/v1/fee-types?page=1&per_page=10')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $parking->id);

        foreach ($retired as $fee) {
            $this->postJson('/v1/transactions', [
                'transaction_date' => '2025-03-10', 'or_number' => '1234523',
                'items' => [['fee_type_id' => $fee->id, 'quantity' => 1]],
            ])->assertUnprocessable()->assertJsonValidationErrors('items.0.fee_type_id');
        }
        $this->assertDatabaseCount('transactions', 0);

        $receipt = Transaction::create([
            'transaction_date' => '2025-03-10', 'status' => 'pending', 'total_amount' => 170,
            'recorded_by' => $user->id, 'or_number' => '1234524',
        ]);
        $savedFee = $receipt->items()->create([
            'fee_type_id' => $retired->first()->id, 'quantity' => 2,
            'unit_price' => 85, 'subtotal' => 170,
        ]);
        $path = "/v1/transactions/{$receipt->id}";
        $this->getJson($path)->assertOk()->assertJsonPath('data.items.0.fee_type.recordable', false);

        $this->putJson($path, ['items' => [['fee_type_id' => $retired->first()->id, 'quantity' => 3]]])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.fee_type_id');
        $this->putJson($path, ['items' => [['fee_type_id' => $retired->last()->id, 'quantity' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.fee_type_id');

        $this->putJson($path, ['items' => [['fee_type_id' => $parking->id, 'quantity' => 1]]])
            ->assertOk()->assertJsonPath('data.total_amount', '220.00')->assertJsonCount(2, 'data.items');
        $this->assertDatabaseHas('transaction_items', [
            'id' => $savedFee->id, 'quantity' => 2, 'unit_price' => 85, 'subtotal' => 170,
        ]);
    }

    public function test_reconciliation_preview_preserves_imported_history_without_transactions(): void
    {
        $user = $this->signIn();
        $date = '2025-03-10';
        $importDate = '2025-02-25';
        Transaction::create([
            'transaction_date' => $date, 'status' => 'completed', 'total_amount' => 500, 'recorded_by' => $user->id,
        ]);
        Transaction::create([
            'transaction_date' => $date, 'status' => 'pending', 'total_amount' => 125, 'recorded_by' => $user->id,
        ]);
        foreach ([$date, $date, $date, $importDate] as $day) {
            RevenueHistory::create(['revenue_date' => $day, 'total_revenue' => 875, 'transaction_count' => 3]);
        }

        $this->artisan('revenue:sync', ['--all' => true, '--dry-run' => true])
            ->expectsOutputToContain('Stored history differs')->assertSuccessful();
        $this->assertDatabaseCount('revenue_histories', 4);
        $this->assertDatabaseCount('transaction_revenue', 0);

        $this->artisan('revenue:sync', ['--all' => true])->assertSuccessful();
        $this->assertDailyRevenue($date, 500, 1);
        $this->assertSame('875.00', RevenueHistory::whereDate('revenue_date', $importDate)->sole()->total_revenue);
        $this->assertDatabaseCount('revenue_histories', 2);
    }

    private function assertFeeExportTotals(string $date, array $rows): void
    {
        $response = $this->get("/v1/dashboard/reports/transaction/xlsx?type=daily&date=$date")->assertOk();
        $file = tempnam(sys_get_temp_dir(), 'pmu-fee-report-');
        try {
            file_put_contents($file, $response->streamedContent());
            $sheet = IOFactory::createReader('Xlsx')->load($file)->getActiveSheet();
            $this->assertEquals($rows, array_slice($sheet->toArray(), 1));
        } finally {
            unlink($file);
        }
    }

    private function signIn(): User
    {
        $user = User::factory()->create();
        foreach (['create transactions', 'edit transactions', 'delete transactions', 'view dashboard', 'view reports'] as $name) {
            $user->givePermissionTo(Permission::create(['name' => $name, 'guard_name' => 'web']));
        }
        $this->actingAs($user);

        return $user;
    }

    private function assertDailyRevenue(string $date, int $total, int $count): void
    {
        $history = RevenueHistory::whereDate('revenue_date', $date)->sole();
        $this->assertSame((float) $total, (float) $history->total_revenue);
        $this->assertSame($count, $history->transaction_count);
        $this->assertSame((float) $total, (float) TransactionRevenue::whereDate('report_date', $date)->sole()->revenue_target);
        $this->getJson("/v1/reports/daily?date=$date")->assertOk()
            ->assertJson(['total' => $total, 'count' => $count]);
    }
}
