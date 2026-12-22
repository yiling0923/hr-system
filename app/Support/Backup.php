<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use ZipArchive;

/** A daily safety copy: the database plus every uploaded file (receipts, photos, letters), in one zip. */
class Backup
{
    public static function dir(): string
    {
        $dir = config('hr.backup.path') ?: storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /** @return list<array{name: string, size: int, at: int}> newest first */
    public static function list(): array
    {
        $out = [];
        foreach (glob(self::dir().'/hr-backup-*.zip') ?: [] as $f) {
            $out[] = ['name' => basename($f), 'size' => (int) filesize($f), 'at' => (int) filemtime($f)];
        }
        usort($out, fn ($a, $b) => $b['name'] <=> $a['name']);

        return $out;
    }

    public static function path(string $name): ?string
    {
        if (! preg_match('/^hr-backup-\d{8}-\d{6}\.zip$/', $name)) {
            return null;
        }
        $p = self::dir().'/'.$name;

        return is_file($p) ? $p : null;
    }

    /** Make a backup now and drop the oldest ones. Returns the file name. */
    public static function run(): string
    {
        $tmp = sys_get_temp_dir().'/hr-db-'.bin2hex(random_bytes(4));
        $conn = config('database.default');
        $dbName = null;
        if ($conn === 'sqlite') {
            $dbName = 'database.sqlite';
            try {
                DB::statement('VACUUM INTO '.DB::getPdo()->quote($tmp));
            } catch (\Throwable) {
                // in a transaction or an in-memory database: write every table as JSON instead
                $dbName = 'database.json';
                $dump = [];
                foreach (DB::select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'") as $tb) {
                    $dump[$tb->name] = DB::table($tb->name)->get();
                }
                file_put_contents($tmp, json_encode($dump));
            }
        } else {
            $c = config("database.connections.{$conn}");
            $dbName = 'database.sql';
            $p = new Process([config('hr.backup.mysqldump') ?: 'mysqldump', '--host='.$c['host'], '--port='.$c['port'], '--user='.$c['username'], '--single-transaction', '--result-file='.$tmp, $c['database']], null, ['MYSQL_PWD' => (string) $c['password']]);
            $p->setTimeout(600);
            $p->run();
            if (! $p->isSuccessful()) {
                throw new \RuntimeException('mysqldump failed: '.trim($p->getErrorOutput()).' (set HR_MYSQLDUMP to the full path of mysqldump if it is not found)');
            }
        }

        $name = 'hr-backup-'.now()->format('Ymd-His').'.zip';
        $zip = new ZipArchive;
        if ($zip->open(self::dir().'/'.$name, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            throw new \RuntimeException('Could not create the backup file.');
        }
        $zip->addFile($tmp, $dbName);
        $root = Storage::disk('local')->path('');
        foreach (Storage::disk('local')->allFiles() as $f) {
            if (! str_starts_with($f, 'backups/') && ! str_starts_with($f, 'livewire-tmp/')) {
                $zip->addFile($root.$f, 'files/'.$f);
            }
        }
        $zip->addFromString('README.txt', "HR system backup made ".now()->format('j M Y H:i').".\n{$dbName} is the whole database. The files folder holds uploaded receipts, photos and letters.\nTo restore: stop the system, put the database back (copy database.sqlite over database/database.sqlite, or import database.sql into MySQL) and copy the files folder back into storage/app/private.\n");
        $zip->close();
        @unlink($tmp);

        foreach (array_slice(self::list(), (int) config('hr.backup.keep', 14)) as $old) {
            @unlink(self::dir().'/'.$old['name']);
        }

        return $name;
    }
}
