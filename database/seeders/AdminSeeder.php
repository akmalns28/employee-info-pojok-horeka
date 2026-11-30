<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('app.default_admin_email');
        if (filled($email)) {
            SeededAccount::create(strtolower(trim($email)), 'Administrator', null, 'admin', defaultAdmin: true);
        }
    }
}
