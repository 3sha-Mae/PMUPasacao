<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InventoryStockPlanningTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_classification_uses_the_minimum_and_budget_uses_the_target(): void
    {
        $user = User::factory()->create();
        foreach (['view inventory', 'view inventory planning', 'edit inventory'] as $name) {
            $user->givePermissionTo(Permission::create(['name' => $name, 'guard_name' => 'web']));
        }
        $this->actingAs($user);
        $item = InventoryItem::create([
            'item_name' => 'Utility buckets', 'category' => 'Materials', 'unit' => 'pcs',
            'minimum_stock' => 20, 'price' => 100,
        ]);
        $endpoint = "/v1/inventory/items/{$item->id}";

        foreach ([[20, 'available', 0], [19, 'low_stock', 1], [4, 'low_stock', 16], [0, 'out_of_stock', 20]] as [$stock, $status, $order]) {
            $item->update(['quantity' => $stock]);
            $this->getJson($endpoint)->assertOk()
                ->assertJsonPath('data.stock_status', $status)
                ->assertJsonPath('data.replenishment_target', 20)
                ->assertJsonPath('data.effective_low_stock_threshold', 19);
            $this->getJson("/v1/inventory/items?status={$status}")->assertOk()->assertJsonPath('data.0.id', $item->id);
            $this->getJson('/v1/inventory/planning')->assertOk()
                ->assertJsonPath('recommended_stock.0.stock_status', $status)
                ->assertJsonPath('recommended_stock.0.suggested_order', $order);
        }

        $item->update(['quantity' => 6, 'restock_target' => 20]);
        $this->postJson($endpoint.'/update', ['low_stock_threshold' => 20])
            ->assertUnprocessable()->assertJsonValidationErrors('low_stock_threshold');
        $this->postJson($endpoint.'/update', ['low_stock_threshold' => 6])->assertOk()
            ->assertJsonPath('data.stock_status', 'low_stock');
        $this->postJson($endpoint.'/update', ['low_stock_threshold' => null])->assertOk()
            ->assertJsonPath('data.stock_status', 'low_stock');

        $item->update(['quantity' => 0, 'minimum_stock' => 0, 'status' => 'inactive']);
        $this->getJson($endpoint)->assertOk()
            ->assertJsonPath('data.stock_status', 'out_of_stock')
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_only_the_port_manager_can_change_prices_and_allocation_costs(): void
    {
        $manager = User::factory()->create();
        $staff = User::factory()->create();
        $edit = Permission::create(['name' => 'edit inventory', 'guard_name' => 'web']);
        $planning = Permission::create(['name' => 'view inventory planning', 'guard_name' => 'web']);
        $manager->assignRole(Role::create(['name' => 'Port Manager', 'guard_name' => 'web']));
        $view = Permission::create(['name' => 'view inventory', 'guard_name' => 'web']);
        $manager->givePermissionTo($view, $planning);
        $staff->givePermissionTo($view, $edit, $planning);
        $item = InventoryItem::create(['item_name' => 'Folders', 'category' => 'Office Supplies', 'unit' => 'pcs', 'price' => 5]);
        $this->actingAs($staff)->postJson("/v1/inventory/items/{$item->id}/price", ['price' => 10])->assertForbidden();
        $this->actingAs($manager)->postJson("/v1/inventory/items/{$item->id}/price", ['price' => 10])->assertOk();
        $this->assertDatabaseHas('inventory_items', ['id' => $item->id, 'price' => 10]);
        $this->postJson("/v1/inventory/items/{$item->id}/price", ['price' => 10.555])
            ->assertUnprocessable()->assertJsonValidationErrors('price');
        $manager->givePermissionTo($edit);

        $allocation = ['month' => '2026-12', 'action' => 'restock', 'urgent' => true, 'quantity' => 2, 'incoming_quantity' => 0];
        $endpoint = "/v1/inventory/planning/items/{$item->id}/allocation";
        $this->putJson($endpoint, $allocation + ['unit_cost' => 12])->assertNoContent();
        $this->actingAs($staff)->putJson($endpoint, [...$allocation, 'unit_cost' => 20])->assertForbidden();
        $this->putJson($endpoint, [...$allocation, 'unit_cost' => null])->assertForbidden();
        $this->putJson('/v1/inventory/planning/allocations', [
            'month' => $allocation['month'], 'entries' => [[
                ...collect($allocation)->except('month')->all(), 'item_id' => $item->id, 'unit_cost' => 20,
            ]],
        ])->assertForbidden();
        $this->putJson($endpoint, [...$allocation, 'reason' => 'Prioritize it'])->assertNoContent();
        $this->assertDatabaseHas('inventory_allocations', ['inventory_item_id' => $item->id, 'unit_cost' => 12, 'reason' => 'Prioritize it']);
    }

    public function test_maximum_stock_budgets_the_first_missing_unit_and_recalculates_after_stock_changes(): void
    {
        $manager = User::factory()->create();
        foreach (['view inventory planning', 'edit inventory'] as $name) {
            $manager->givePermissionTo(Permission::create(['name' => $name, 'guard_name' => 'web']));
        }
        $this->actingAs($manager);
        $item = InventoryItem::create([
            'item_name' => 'Cleaning agent', 'category' => 'Materials', 'unit' => 'pcs',
            'quantity' => 20, 'minimum_stock' => 4, 'price' => 125,
        ]);
        $url = "/v1/inventory/planning/items/{$item->id}/minimum-stock";
        $this->postJson($url, ['id' => $item->id, 'minimum_stock' => 4, 'restock_target' => 4])
            ->assertOk()->assertJsonPath('item.restock_target', 4);
        $this->postJson($url, ['id' => $item->id, 'minimum_stock' => 4, 'restock_target' => 3])
            ->assertUnprocessable()->assertJsonValidationErrors('restock_target');
        $this->postJson($url, ['id' => $item->id, 'minimum_stock' => 4, 'restock_target' => 20])->assertOk();

        $this->getJson('/v1/inventory/planning')->assertOk()
            ->assertJsonPath('recommended_stock.0.stock_status', 'available')
            ->assertJsonPath('recommended_stock.0.suggested_order', 0);

        $stockUrl = "/v1/inventory/items/{$item->id}";
        foreach ([1, 2] as $missing) {
            $this->postJson($stockUrl.'/deduct-stock', ['quantity' => 1, 'deduction_reason' => 'operations'])->assertOk();
            $this->getJson('/v1/inventory/planning')->assertOk()
                ->assertJsonPath('recommended_stock.0.stock_status', 'available')
                ->assertJsonPath('recommended_stock.0.suggested_order', $missing)
                ->assertJsonPath('recommended_stock.0.estimated_cost', $missing * 125);
        }
        $this->postJson($stockUrl.'/deduct-stock', ['quantity' => 15, 'deduction_reason' => 'operations'])->assertOk();
        $this->getJson('/v1/inventory/planning')->assertOk()
            ->assertJsonPath('recommended_stock.0.stock_status', 'low_stock')
            ->assertJsonPath('recommended_stock.0.restock_target', 20)
            ->assertJsonPath('recommended_stock.0.suggested_order', 17)
            ->assertJsonPath('recommended_stock.0.estimated_cost', 2125);

        $this->postJson($stockUrl.'/deduct-stock', ['quantity' => 3, 'deduction_reason' => 'operations'])->assertOk();
        $this->getJson('/v1/inventory/planning')->assertOk()
            ->assertJsonPath('recommended_stock.0.stock_status', 'out_of_stock')
            ->assertJsonPath('recommended_stock.0.suggested_order', 20);

        $this->postJson($stockUrl.'/add-stock', ['quantity' => 20])->assertOk();
        $this->getJson('/v1/inventory/planning')->assertOk()->assertJsonPath('recommended_stock.0.suggested_order', 0);
        $this->postJson($stockUrl.'/update', ['item_name' => 'Cleaner'])->assertOk()->assertJsonPath('data.restock_target', 20);
        $this->postJson($stockUrl.'/update', ['restock_target' => null])->assertOk()->assertJsonPath('data.restock_target', null);
    }

    public function test_recommendations_use_complete_months_of_classified_operations_issues(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::create(['name' => 'view inventory planning', 'guard_name' => 'web']));
        $this->actingAs($user);
        $defaults = ['category' => 'Materials', 'quantity' => 12, 'unit' => 'pieces', 'minimum_stock' => 0, 'price' => 10];
        $consumable = InventoryItem::create($defaults + ['item_name' => 'Supplies']);
        $untracked = InventoryItem::create(['item_name' => 'Untracked stock', 'quantity' => 20] + $defaults);
        $damaged = InventoryItem::create(['category' => 'Equipment', 'status' => 'damaged', 'item_name' => 'Damaged equipment'] + $defaults);

        foreach ([
            [$consumable, '2026-09-02', 60, 'operations'],
            [$consumable, '2026-10-02', 62, 'operations'],
            [$consumable, '2026-11-02', 60, 'operations'],
            [$consumable, '2026-11-03', 1, 'damage'],
            [$consumable, '2026-11-04', 1, 'adjustment'],
            [$consumable, '2026-11-05', 1, null],
            [$consumable, '2026-12-01', 100, 'operations'],
            [$untracked, '2026-09-02', 5, null],
        ] as [$item, $date, $quantity, $reason]) {
            $this->travelTo(CarbonImmutable::parse($date.'T10:00:00Z'));
            InventoryLog::create([
                'inventory_item_id' => $item->id, 'action' => 'deduct', 'quantity_changed' => -$quantity,
                'deduction_reason' => $reason, 'user_id' => $user->id,
            ]);
        }
        $this->travelTo(CarbonImmutable::parse('2026-12-04T10:00:00Z'));
        $response = $this->getJson('/v1/inventory/planning')->assertOk()
            ->assertJsonPath('stock_planning.period_start', '2026-09-01')
            ->assertJsonPath('stock_planning.period_end', '2026-11-30');
        $recommendations = collect($response->json('recommended_stock'))->keyBy('item_id');
        $row = $recommendations[$consumable->id];
        $this->assertEquals(['2026-09' => 60, '2026-10' => 62, '2026-11' => 60], $row['monthly_usage']);
        $this->assertEquals(2, $row['average_daily_usage']);
        $this->assertSame(19, $row['reorder_point']);
        $this->assertSame(47, $row['target_stock']);
        $this->assertSame(35, $row['suggested_order']);
        $this->assertEquals(350, $row['estimated_cost']);
        $this->assertSame('Review stock manually', $recommendations[$untracked->id]['action']);
        $this->assertNull($recommendations[$untracked->id]['suggested_order']);
        $this->assertSame('Inspect or repair', $recommendations[$damaged->id]['action']);

        $consumable->update(['quantity' => 20]);
        $this->getJson('/v1/inventory/planning')->assertOk()->assertJsonFragment([
            'item_id' => $consumable->id, 'action' => 'Monitor stock', 'suggested_order' => 0,
        ]);
        $this->travelBack();
    }

    public function test_stock_deduction_records_reason_and_refuses_overdraw(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::create(['name' => 'edit inventory', 'guard_name' => 'web']));
        $item = InventoryItem::create(['item_name' => 'Supplies', 'category' => 'Materials', 'unit' => 'pieces', 'quantity' => 8]);
        $endpoint = "/v1/inventory/items/{$item->id}/deduct-stock";
        $this->actingAs($user)->postJson($endpoint, ['quantity' => 2, 'deduction_reason' => 'operations'])->assertOk();
        $this->postJson($endpoint, ['quantity' => 7, 'deduction_reason' => 'damage'])->assertUnprocessable();
        $this->assertSame(6, $item->refresh()->quantity);
        $this->assertDatabaseHas('inventory_logs', [
            'inventory_item_id' => $item->id, 'quantity_changed' => -2, 'deduction_reason' => 'operations',
        ]);
        $this->assertDatabaseCount('inventory_logs', 1);
    }

    public function test_editing_other_fields_keeps_existing_inventory_status(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::create(['name' => 'edit inventory', 'guard_name' => 'web']));
        $this->actingAs($user);

        foreach (['inactive', 'damaged'] as $status) {
            $item = InventoryItem::create([
                'item_name' => 'Supplies', 'category' => 'Materials', 'quantity' => 0, 'unit' => 'pieces', 'status' => $status,
            ]);
            $url = "/v1/inventory/items/{$item->id}/update";
            $this->postJson($url, ['item_name' => 'Office supplies'])
                ->assertOk()->assertJsonPath('data.status', $status);
            $this->postJson($url, ['status' => 'out_of_stock'])
                ->assertOk()->assertJsonPath('data.status', 'out_of_stock');
        }
    }

    public function test_inventory_recommends_restocking_at_the_configured_minimum(): void
    {
        $user = User::factory()->create();
        foreach (['view inventory', 'view inventory planning', 'edit inventory'] as $name) {
            $user->givePermissionTo(Permission::create(['name' => $name, 'guard_name' => 'web']));
        }
        $this->actingAs($user);
        $item = InventoryItem::create([
            'item_name' => 'Printer ink', 'category' => 'Office Supplies', 'category_type' => 'supplies',
            'unit' => 'cartridges', 'quantity' => 7, 'minimum_stock' => 6, 'low_stock_threshold' => 5, 'average_daily_usage' => 2,
        ]);
        $url = "/v1/inventory/items/{$item->id}";
        $this->getJson($url)->assertOk()->assertJsonPath('data.recommended_action', 'No restock needed');
        $this->postJson($url.'/deduct-stock', ['quantity' => 2, 'deduction_reason' => 'operations'])
            ->assertOk()->assertJsonPath('data.stock_status', 'low_stock')
            ->assertJsonPath('data.minimum_stock', 6)
            ->assertJsonPath('data.recommended_action', 'Refill or purchase stock');
        $this->getJson('/v1/inventory/items?status=low_stock')
            ->assertOk()->assertJsonPath('data.0.id', $item->id);
        $this->getJson('/v1/inventory/planning')
            ->assertOk()->assertJsonPath('recommended_stock.0.action', 'Replenish to maximum');
        $this->postJson($url.'/deduct-stock', ['quantity' => 5, 'deduction_reason' => 'operations'])
            ->assertOk()->assertJsonPath('data.recommended_action', 'Restock now');
        $this->postJson($url.'/add-stock', ['quantity' => 6])
            ->assertOk()->assertJsonPath('data.minimum_stock', 6)
            ->assertJsonPath('data.recommended_action', 'No restock needed');
        $this->postJson($url.'/update', ['minimum_stock' => 7])
            ->assertOk()->assertJsonPath('data.minimum_stock', 7)
            ->assertJsonPath('data.stock_status', 'low_stock')
            ->assertJsonPath('data.recommended_action', 'Refill or purchase stock');
    }

    public function test_restock_request_survives_a_partial_delivery_and_resolves_at_minimum(): void
    {
        $viewer = User::factory()->create();
        $manager = User::factory()->create();
        $view = Permission::create(['name' => 'view inventory planning', 'guard_name' => 'web']);
        $edit = Permission::create(['name' => 'edit inventory', 'guard_name' => 'web']);
        $viewer->givePermissionTo($view);
        $manager->givePermissionTo($view, $edit);
        $item = InventoryItem::create([
            'item_name' => 'Ink', 'category' => 'Office Supplies', 'unit' => 'cartridges',
            'quantity' => 2, 'minimum_stock' => 5, 'restock_target' => 6, 'low_stock_threshold' => 5,
        ]);
        $requestUrl = "/v1/inventory/planning/items/{$item->id}/restock-request";
        $stockUrl = "/v1/inventory/items/{$item->id}";
        $this->actingAs($viewer)->postJson($requestUrl)->assertForbidden();

        $this->travelTo(CarbonImmutable::parse('2026-12-05T03:00:00Z'));
        $recordedAt = $this->actingAs($manager)->postJson($requestUrl)->assertOk()->json('restock_requested_at');
        $this->assertNotNull($recordedAt);
        $this->assertEquals($manager->id, $item->refresh()->restock_requested_by);
        $this->travel(1)->hour();
        $this->postJson($requestUrl)->assertOk()->assertJsonPath('restock_requested_at', $recordedAt);

        $this->postJson($stockUrl.'/deduct-stock', ['quantity' => 2])->assertOk();
        $this->getJson('/v1/inventory/planning')->assertOk()
            ->assertJsonPath('recommended_stock.0.stock_status', 'out_of_stock')
            ->assertJsonPath('recommended_stock.0.restock_requested_at', $recordedAt);
        $this->postJson($stockUrl.'/add-stock', ['quantity' => 4])->assertOk();
        $this->getJson('/v1/inventory/planning')->assertOk()
            ->assertJsonPath('recommended_stock.0.stock_status', 'low_stock')
            ->assertJsonPath('recommended_stock.0.restock_requested_at', $recordedAt);
        $this->postJson($stockUrl.'/add-stock', ['quantity' => 1])->assertOk();
        $this->getJson('/v1/inventory/planning')->assertOk()
            ->assertJsonPath('recommended_stock.0.stock_status', 'available')
            ->assertJsonPath('recommended_stock.0.restock_requested_at', null);
        $this->assertNull($item->refresh()->restock_requested_by);
        $this->postJson($requestUrl)->assertUnprocessable();

        $this->postJson($stockUrl.'/deduct-stock', ['quantity' => 1])->assertOk();
        $this->postJson($requestUrl)->assertOk();
        $this->assertNotSame($recordedAt, $item->refresh()->restock_requested_at?->toISOString());
        $this->travelBack();
    }

    public function test_allocation_estimates_are_saved_per_month_and_require_edit_permission(): void
    {
        $viewer = User::factory()->create();
        $manager = User::factory()->create();
        $manager->assignRole(Role::create(['name' => 'Port Manager', 'guard_name' => 'web']));
        $view = Permission::create(['name' => 'view inventory planning', 'guard_name' => 'web']);
        $edit = Permission::create(['name' => 'edit inventory', 'guard_name' => 'web']);
        $viewer->givePermissionTo($view);
        $manager->givePermissionTo($view, $edit);
        $supply = InventoryItem::create(['item_name' => 'Folders', 'category' => 'Office Supplies', 'unit' => 'pieces']);
        $equipment = InventoryItem::create(['item_name' => 'Pump', 'category' => 'Equipment', 'unit' => 'unit']);
        $url = "/v1/inventory/planning/items/{$supply->id}/allocation";
        $estimate = [
            'month' => '2026-12', 'action' => 'restock', 'urgent' => true,
            'quantity' => null, 'incoming_quantity' => 3, 'unit_cost' => 12.5,
        ];
        $this->actingAs($viewer)->putJson($url, $estimate)->assertForbidden();
        $this->actingAs($manager)->putJson($url, $estimate)->assertNoContent();
        $this->putJson($url, [...$estimate, 'quantity' => 10])->assertNoContent();
        $this->putJson($url, [...$estimate, 'month' => '2027-01', 'unit_cost' => null])->assertNoContent();
        $this->putJson("/v1/inventory/planning/items/{$equipment->id}/allocation", [
            ...$estimate, 'action' => 'repair', 'urgent' => false, 'quantity' => 1, 'unit_cost' => 750,
        ])->assertNoContent();
        $this->putJson($url, [...$estimate, 'action' => 'repair'])->assertUnprocessable();
        $this->putJson($url, [...$estimate, 'unit_cost' => -10])->assertUnprocessable();
        $this->assertDatabaseCount('inventory_allocations', 3);

        $this->actingAs($viewer)->getJson('/v1/inventory/planning/allocations?month=2026-12')
            ->assertOk()->assertJsonCount(2)->assertJsonFragment([
                'item_id' => $supply->id, 'quantity' => 10, 'unit_cost' => 12.5, 'incoming_quantity' => 3,
            ])->assertJsonFragment([
                'item_id' => $equipment->id, 'action' => 'repair', 'unit_cost' => 750, 'incoming_quantity' => 0,
            ]);
        $this->getJson('/v1/inventory/planning/allocations?month=2027-01')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.unit_cost', null);
        $this->getJson('/v1/inventory/planning/allocations?month=2026-13')->assertUnprocessable();
    }

    public function test_bulk_stock_estimates_save_together_without_overwriting_unselected_items(): void
    {
        $planner = User::factory()->create();
        $editor = User::factory()->create();
        $editor->assignRole(Role::create(['name' => 'Port Manager', 'guard_name' => 'web']));
        $view = Permission::create(['name' => 'view inventory planning', 'guard_name' => 'web']);
        $planner->givePermissionTo($view);
        $editor->givePermissionTo($view, Permission::create(['name' => 'edit inventory', 'guard_name' => 'web']));
        $supply = InventoryItem::create(['item_name' => 'Folders', 'category' => 'Office Supplies', 'unit' => 'pieces']);
        $equipment = InventoryItem::create(['item_name' => 'Pump', 'category' => 'Equipment', 'unit' => 'unit']);
        $material = InventoryItem::create(['item_name' => 'Buckets', 'category' => 'Materials', 'unit' => 'pieces']);
        $url = '/v1/inventory/planning/allocations';
        $stock = ['item_id' => $supply->id, 'action' => 'restock', 'urgent' => true,
            'quantity' => 2, 'incoming_quantity' => 0, 'unit_cost' => 15];
        $repair = [...$stock, 'item_id' => $equipment->id, 'action' => 'repair', 'quantity' => 1, 'unit_cost' => 450];
        $other = [...$stock, 'item_id' => $material->id, 'quantity' => 7];
        $batch = ['month' => '2026-12', 'entries' => [$stock, $repair]];

        $this->actingAs($planner)->putJson($url, $batch)->assertForbidden();
        $this->actingAs($editor)->putJson($url, [...$batch, 'entries' => [$other]])->assertNoContent();
        $this->putJson($url, [...$batch, 'entries' => [$stock, $stock]])
            ->assertUnprocessable()->assertJsonValidationErrors('entries.0.item_id');
        $this->putJson($url, [...$batch, 'entries' => [$stock, [...$repair, 'action' => 'restock']]])
            ->assertUnprocessable()->assertJsonValidationErrors('entries.1.action');
        $this->assertDatabaseCount('inventory_allocations', 1);

        $this->putJson($url, $batch)->assertNoContent();
        $this->putJson($url, [...$batch, 'entries' => [[...$stock, 'quantity' => 3], $repair]])->assertNoContent();
        $this->assertDatabaseCount('inventory_allocations', 3);
        $this->assertDatabaseHas('inventory_allocations', ['inventory_item_id' => $supply->id, 'quantity' => 3]);
        $this->assertDatabaseHas('inventory_allocations', ['inventory_item_id' => $equipment->id, 'unit_cost' => 450]);
        $this->assertDatabaseHas('inventory_allocations', ['inventory_item_id' => $material->id, 'quantity' => 7]);
    }
}
