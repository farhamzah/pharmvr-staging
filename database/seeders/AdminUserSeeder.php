<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        throw new RuntimeException('Legacy account/demo seeding is disabled. Use studio:provision-admin for a new administrator, or isolated test factories.');
    }
}
