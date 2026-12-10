<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            StateSeeder::class,
        ]);

        if (app()->isLocal()) {
            User::factory()->create([
                'name' => 'Admin BSKK (dev)',
                'email' => 'admin@example.com',
            ])->assignRole(Role::AdminBskk->value);
        }
    }
}
