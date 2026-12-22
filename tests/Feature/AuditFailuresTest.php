<?php

namespace Tests\Feature;

use App\Livewire\AuditHistory;
use App\Models\AuditLog;
use App\Support\Audit;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class AuditFailuresTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCompanySeeder::class);
    }

    public function test_every_line_has_a_result_and_old_ones_count_as_success(): void
    {
        $this->signInAs('Ellie');
        $l = Audit::record('Something Done', 'X');
        $this->assertSame('Success', $l->fresh()->outcome);
        $f = Audit::failure('Something Broke', 'X', 'Boom');
        $this->assertSame('Failed', $f->fresh()->outcome);
        $this->assertSame('Boom', $f->fresh()->error);
    }

    public function test_a_wrong_password_is_written_as_failed(): void
    {
        $this->post('/login', ['email' => 'ellie@ln-worldwide.example', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $l = AuditLog::where('action', 'Sign In Failed')->first();
        $this->assertNotNull($l);
        $this->assertSame('Failed', $l->outcome);
        $this->assertSame('ellie@ln-worldwide.example', $l->target);
        $this->assertStringNotContainsString('wrong', json_encode($l->toArray()));   // the password is never kept
    }

    public function test_server_errors_and_refused_access_are_written_as_failed(): void
    {
        Route::middleware('web')->get('/_boom', fn () => throw new \RuntimeException('Kaboom'));
        $this->signInAs('Ellie');
        $this->get('/_boom')->assertStatus(500);
        $e = AuditLog::where('action', 'System Error')->first();
        $this->assertNotNull($e);
        $this->assertStringContainsString('RuntimeException: Kaboom', $e->error);

        $this->signInAs('Rex');
        $this->get(route('people.information', 'LN-001'))->assertForbidden();
        $this->assertTrue(AuditLog::where('action', 'Access Denied')->where('outcome', 'Failed')->exists());
    }

    public function test_filter_export_and_copy_for_ai(): void
    {
        $this->signInAs('Ellie');
        Audit::record('Fine Thing', 'A');
        $f = Audit::failure('System Error', 'page', 'ErrorException: Undefined variable $me (bell.blade.php:18)');

        $p = Livewire::test(AuditHistory::class)->assertSee('Fine Thing')->assertSee('Undefined variable');
        $p->set('result', 'Failed')->assertViewHas('logs', fn ($l) => $l->count() === 1 && $l->first()->failed())->assertSee('System Error');
        $p->call('copyForAi', $f->id)->assertDispatched('copy-text', fn ($n, $params) => str_contains($params['text'], 'Undefined variable $me') && str_contains($params['text'], 'Problem report'));

        $res = $p->set('result', '')->call('exportJson');
        $res->assertFileDownloaded();
        $this->assertTrue(AuditLog::where('action', 'Audit History Exported')->exists());
    }

    public function test_bulk_ticked_rows_only(): void
    {
        $this->signInAs('Ellie');
        $a = Audit::record('Tick Me', 'A');
        Audit::record('Leave Me', 'B');
        $p = Livewire::test(AuditHistory::class)->set('selected', [(string) $a->id])->assertSee('1 Selected');
        $p->call('exportJson')->assertFileDownloaded();
        $log = AuditLog::where('action', 'Audit History Exported')->first();
        $this->assertStringContainsString('1 entries', $log->detail);
    }
}
