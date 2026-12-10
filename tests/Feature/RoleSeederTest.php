<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class RoleSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_every_system_role_and_is_idempotent(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->assertSame(count(Role::cases()), RoleModel::count());

        foreach (Role::cases() as $role) {
            $this->assertDatabaseHas('roles', ['name' => $role->value, 'guard_name' => 'web']);
        }
    }

    public function test_a_user_can_be_assigned_a_role(): void
    {
        $this->seed(RoleSeeder::class);

        $user = User::factory()->create();
        $user->assignRole(Role::GuruBesar->value);

        $this->assertTrue($user->hasRole(Role::GuruBesar->value));
        $this->assertFalse($user->hasRole(Role::AdminBskk->value));
    }

    public function test_privileged_roles_require_mfa(): void
    {
        $this->assertFalse(Role::Jurulatih->requiresMfa());
        $this->assertFalse(Role::GuruBesar->requiresMfa());
        $this->assertTrue(Role::PenyelarasJpn->requiresMfa());
        $this->assertTrue(Role::Kewangan->requiresMfa());
        $this->assertTrue(Role::AdminBskk->requiresMfa());
    }
}
