<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_admin_when_missing(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('email', 'admin@tradeops.test')->first();

        $this->assertNotNull($admin);
        $this->assertTrue(Hash::check('password', $admin->password));
    }

    public function test_seeder_does_not_overwrite_existing_admin_password(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('email', 'admin@tradeops.test')->firstOrFail();
        $admin->update(['password' => 'kept-secret']);

        $this->seed(DatabaseSeeder::class);

        $admin->refresh();

        $this->assertTrue(Hash::check('kept-secret', $admin->password));
        $this->assertFalse(Hash::check('password', $admin->password));
    }
}
