<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(FoundationSeeder::class);

        if (app()->environment(['local', 'testing'])) {
            $this->call(TestingSeeder::class);
        }
    }
}
