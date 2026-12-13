<?php

namespace Tests\Feature;

use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SuperAdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_seeder_creates_superadmin(): void
    {
        $this->seed(SuperAdminSeeder::class);

        $user = $this->app['db']->table('users')->where('email', 'admin@example.com')->first();

        $this->assertNotNull($user);
        $this->assertSame('superadmin', $user->role);
        $this->assertTrue(Hash::check('password-long', $user->password_hash));
    }

    public function test_superadmin_seeder_is_idempotent(): void
    {
        $this->seed(SuperAdminSeeder::class);
        $this->seed(SuperAdminSeeder::class);

        $this->assertSame(
            1,
            $this->app['db']->table('users')->where('email', 'admin@example.com')->count()
        );
    }

    public function test_superadmin_seeder_supports_a_users_table_without_a_name_column(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('name');
        });

        $this->seed(SuperAdminSeeder::class);

        $user = $this->app['db']->table('users')->where('email', 'admin@example.com')->first();

        $this->assertNotNull($user);
        $this->assertSame('superadmin', $user->role);
        $this->assertTrue(Hash::check('password-long', $user->password_hash));
    }
}
