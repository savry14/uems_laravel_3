<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Perform essential database initialization.
     *
     * Application data is created exclusively through the API. Keep this
     * seeder empty so `php artisan db:seed` never adds sample users, events,
     * or registrations.
     */
    public function run(): void {}
}
