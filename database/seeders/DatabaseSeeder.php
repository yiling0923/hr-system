<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DemoCompanySeeder::class);
        $this->call(DemoRecruitmentSeeder::class);
        $this->call(DemoTimeSeeder::class);
        $this->call(DemoAttendanceSeeder::class);
        $this->call(DemoClaimsSeeder::class);
        $this->call(DemoPayrollSeeder::class);
        $this->call(TemplateSeeder::class);
        $this->call(SystemAdminSeeder::class);
    }
}
