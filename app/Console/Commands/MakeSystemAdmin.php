<?php

namespace App\Console\Commands;

use App\Support\SystemAdmin;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class MakeSystemAdmin extends Command
{
    protected $signature = 'hr:system-admin {email} {--name=System Admin} {--password=}';

    protected $description = 'Create (or reset) a system administrator login. It is not a person: it never shows in People, teams or the org chart.';

    public function handle(): int
    {
        $password = $this->option('password') ?: Str::password(14, symbols: false);
        $user = SystemAdmin::make($this->option('name'), $this->argument('email'), $password);
        $this->info("System administrator ready: {$user->email}");
        if (! $this->option('password')) {
            $this->line("Password: {$password}  (change it after the first sign-in)");
        }

        return self::SUCCESS;
    }
}
