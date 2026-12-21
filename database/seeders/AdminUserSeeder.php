<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    /**
     * Ensure a default admin account exists.
     */
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => env('DEFAULT_ADMIN_EMAIL', 'admin@num.edu.kh')],
            [
                'name' => env('DEFAULT_ADMIN_NAME', 'NUM Admin'),
                'password' => env('DEFAULT_ADMIN_PASSWORD', 'password123'),
                'role' => User::ROLE_ADMIN,
            ]
        );
    }
}
