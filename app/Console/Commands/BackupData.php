<?php

namespace App\Console\Commands;

use App\Support\Audit;
use App\Support\Backup;
use Illuminate\Console\Command;

class BackupData extends Command
{
    protected $signature = 'hr:backup';

    protected $description = 'Save a zip of the database and all uploaded files, and delete old backups';

    public function handle(): int
    {
        try {
            $name = Backup::run();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            Audit::failure('Backup Failed', 'BACKUP', $e->getMessage());

            return self::FAILURE;
        }
        Audit::record('Backup Created', $name, 'Automatic daily backup');
        $this->info("Backup saved: {$name}");

        return self::SUCCESS;
    }
}
