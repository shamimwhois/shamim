<?php

namespace Database\Seeders;

use App\Enums\AccountRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Creates the local development demo accounts (one per role).
 *
 * Refuses to execute in production so default demo credentials can never be
 * accidentally seeded into a live environment. Idempotent across repeated runs.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('UserSeeder must never be executed in production.');
        }

        $accounts = [
            [
                'name' => (string) config('portfolio.author.name', 'Test User'),
                'email' => 'test@example.com',
                'role' => AccountRole::Admin,
            ],
            [
                'name' => 'Sam Seller',
                'email' => 'seller@example.com',
                'role' => AccountRole::Seller,
            ],
            [
                'name' => 'Robin Reader',
                'email' => 'user@example.com',
                'role' => AccountRole::User,
            ],
        ];

        foreach ($accounts as $account) {
            if (User::query()->where('email', $account['email'])->exists()) {
                continue;
            }

            User::factory()->create($account);
        }
    }
}
