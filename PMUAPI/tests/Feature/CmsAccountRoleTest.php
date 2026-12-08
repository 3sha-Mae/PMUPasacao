<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CmsAccountRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_managers_can_assign_other_account_roles_and_the_change_is_audited(): void
    {
        $managerRole = Role::create(['name' => 'Port Manager']);
        $statisticianRole = Role::create(['name' => 'Statistician']);
        $editUsers = Permission::create(['name' => 'edit users']);
        $createUsers = Permission::create(['name' => 'create users']);
        $managerRole->givePermissionTo($editUsers, $createUsers);
        $statisticianRole->givePermissionTo($editUsers, $createUsers);
        $manager = User::factory()->create()->assignRole($managerRole);
        $statistician = User::factory()->create()->assignRole($statisticianRole);
        $target = User::factory()->create()->assignRole($statisticianRole);
        $path = '/v1/users/'.$target->id;

        $this->actingAs($statistician)->putJson($path, ['roles' => ['Port Manager']])->assertForbidden();
        $this->putJson('/v1/users/'.$manager->id, ['password' => 'Temporary-QA-99'])->assertForbidden();
        $this->putJson('/v1/users/'.$statistician->id, ['name' => 'Own account update'])->assertOk()
            ->assertJsonPath('data.roles', ['Statistician']);
        $this->postJson('/v1/users', [
            'name' => 'QA account', 'email' => 'uncreated@example.test',
            'password' => 'Temporary-QA-42', 'roles' => ['Port Manager'],
        ])->assertForbidden();
        $this->assertSame(['Statistician'], $target->fresh()->getRoleNames()->all());

        $this->actingAs($manager)->putJson('/v1/users/'.$manager->id, ['roles' => ['Statistician']])
            ->assertForbidden();
        $this->putJson($path, ['roles' => ['Unknown role']])->assertUnprocessable();
        $this->putJson($path, ['roles' => ['Port Manager']])->assertOk()
            ->assertJsonPath('data.roles', ['Port Manager']);
        $this->putJson($path, ['name' => 'Updated only'])->assertOk()
            ->assertJsonPath('data.roles', ['Port Manager']);
        $this->putJson($path, ['roles' => ['Statistician']])->assertOk()
            ->assertJsonPath('data.roles', ['Statistician']);

        $audit = AuditLog::query()->where('table_name', 'users')->where('record_id', $target->id)->latest('id')->firstOrFail();
        $this->assertSame(['Port Manager'], $audit->old_values['roles']);
        $this->assertSame(['Statistician'], $audit->new_values['roles']);
    }
}
