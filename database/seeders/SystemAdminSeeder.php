<?php

namespace Database\Seeders;

use App\Support\SystemAdmin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Two system administrator logins. In demo mode the password is "password"; otherwise a random one is printed once. */
class SystemAdminSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([['System Admin 1', 'admin1@ln-worldwide.example'], ['System Admin 2', 'admin2@ln-worldwide.example']] as [$name, $email]) {
            $password = config('hr.demo') ? 'password' : Str::password(14, symbols: false);
            SystemAdmin::make($name, $email, $password);
            $this->command?->info(config('hr.demo') ? "{$email} (demo password)" : "{$email} password: {$password}");
        }
    }
}
