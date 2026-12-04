<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/**
 * Mock governorship results for testing (NOT real figures). Same as `php artisan results:demo`:
 * they go into a separate "DEMO – Governorship (test data)" election, so real elections are
 * never touched. Remove them with `php artisan results:demo --clear`.
 */
class ResultSeeder extends Seeder
{
    public function run(): void
    {
        Artisan::call('results:demo', ['--force' => true]);
        $this->command?->getOutput()->write(Artisan::output());
    }
}
