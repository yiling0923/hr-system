<?php

namespace App\Console\Commands;

use App\Support\Lifecycle;
use Illuminate\Console\Command;

class ProcessExits extends Command
{
    protected $signature = 'hr:process-exits';

    protected $description = 'Move people whose last working day has passed to Exited and re-assign their direct reports';

    public function handle(): int
    {
        $this->info(Lifecycle::processExits().' people moved to Exited.');

        return self::SUCCESS;
    }
}
