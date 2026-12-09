<?php

namespace Tests\Feature;

use App\Models\Stakeholder;
use App\Models\StakeholderType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class StakeholderExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdf_and_excel_source_export_all_matching_records_independent_of_list_pagination(): void
    {
        $user = User::factory()->create();
        $type = StakeholderType::create(['name' => 'Buyer']);
        $otherType = StakeholderType::create(['name' => 'Renter']);

        for ($row = 1; $row <= 43; $row++) {
            Stakeholder::create([
                'name' => 'Export fixture '.$row,
                'official_receipt' => sprintf('%07d', $row),
                'stakeholder_type_id' => $row === 43 ? $otherType->id : $type->id,
                'status' => 'active',
            ]);
        }
        Stakeholder::create([
            'name' => 'Outside search', 'official_receipt' => '1000000',
            'stakeholder_type_id' => $type->id, 'status' => 'inactive',
        ]);

        $query = '?search=Export+fixture&stakeholder_type_id='.$type->id;
        $pdf = '/v1/stakeholders/export/pdf';
        $this->getJson($pdf.$query)->assertUnauthorized();
        $this->actingAs($user)->getJson($pdf.$query)->assertForbidden();
        $user->givePermissionTo(Permission::create(['name' => 'view stakeholders', 'guard_name' => 'web']));

        $this->getJson('/v1/stakeholders'.$query.'&page=1&per_page=10')->assertOk()
            ->assertJsonCount(10, 'data')->assertJsonPath('meta.total', 42);
        $this->getJson('/v1/stakeholders'.$query)->assertOk()->assertJsonCount(42, 'data')
            ->assertJsonPath('data.41.name', 'Export fixture 42')
            ->assertJsonMissing(['name' => 'Export fixture 43']);

        $response = $this->get($pdf.$query.'&page=1&per_page=10')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertGreaterThan(1, preg_match_all('/\/Type\s*\/Page\b/', $response->getContent()));

        $this->get($pdf.'?search=no+such+stakeholder')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }
}
