<?php

namespace Tests\Feature;

use App\Livewire\Admin\Settings;
use App\Models\Employee;
use App\Support\Backup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['hr.backup.path' => sys_get_temp_dir().'/hr-bk-'.uniqid(), 'hr.backup.keep' => 2]);
    }

    public function test_a_backup_zip_holds_the_database_and_the_uploaded_files_and_old_ones_are_dropped(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('receipts/a.pdf', 'x');
        $this->artisan('hr:backup')->assertSuccessful();
        $name = Backup::list()[0]['name'];
        $zip = new \ZipArchive;
        $zip->open(Backup::path($name));
        $this->assertNotFalse($zip->locateName('files/receipts/a.pdf'));
        $this->assertNotFalse($zip->locateName('README.txt'));
        $this->assertTrue($zip->locateName('database.sqlite') !== false || $zip->locateName('database.json') !== false);
        $zip->close();
        $this->assertDatabaseHas('audit_logs', ['action' => 'Backup Created']);

        touch(Backup::dir().'/hr-backup-20200101-000000.zip');
        touch(Backup::dir().'/hr-backup-20200102-000000.zip');
        Backup::run();
        $this->assertCount(2, Backup::list());   // only the newest two stay
    }

    public function test_only_people_who_can_open_settings_download_backups(): void
    {
        Storage::fake('local');
        $name = Backup::run();
        $rex = Employee::whereHas('user', fn ($q) => $q->where('email', 'rex@ln-worldwide.example'))->firstOrFail();
        $this->actingAs($rex->user)->get(route('backups.download', $name))->assertForbidden();
        $hr = Employee::whereHas('user', fn ($q) => $q->where('email', 'ellie@ln-worldwide.example'))->firstOrFail();
        $this->actingAs($hr->user)->get(route('backups.download', $name))->assertOk();
        $this->get(route('backups.download', '../.env'))->assertNotFound();
        \Illuminate\Support\Carbon::setTestNow(now()->addMinute());
        Livewire::test(Settings::class)->call('backupNow');
        \Illuminate\Support\Carbon::setTestNow();
        $this->assertCount(2, Backup::list());
    }
}
