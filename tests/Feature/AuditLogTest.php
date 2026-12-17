<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Support\Audit;
use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCompanySeeder::class);
    }

    public function test_an_entry_records_who_what_and_about_whom(): void
    {
        $ellie = $this->signInAs('Ellie');
        $rex = Employee::where('name', 'Rex')->first();

        $log = Audit::record('Details Edited', 'LN-011', 'Phone updated', $rex);

        $this->assertSame($ellie->id, $log->actor_id);
        $this->assertSame('Ellie', $log->actor_name);
        $this->assertSame('HR Admin', $log->actor_role);
        $this->assertSame($rex->id, $log->employee_id);
    }

    public function test_an_entry_cannot_be_edited(): void
    {
        $log = Audit::record('Something', 'X');

        $this->expectException(LogicException::class);
        $log->update(['detail' => 'changed']);
    }

    public function test_an_entry_cannot_be_deleted(): void
    {
        $log = Audit::record('Something', 'X');

        try {
            $log->delete();
            $this->fail('Deleting an audit entry should not be possible.');
        } catch (LogicException) {
            $this->assertDatabaseHas('audit_logs', ['id' => $log->id]);
        }
    }

    public function test_ceo_gm_and_hr_see_every_entry_but_staff_only_their_own(): void
    {
        $rex = Employee::where('name', 'Rex')->first();
        $gary = Employee::where('name', 'Gary')->first();
        Audit::record('About Rex', 'LN-011', null, $rex);
        Audit::record('About Gary', 'LN-0xx', null, $gary);

        $all = AuditLog::count();
        foreach (['Ah Fa', 'Leon Ong', 'Ellie'] as $name) {
            $this->assertSame($all, AuditLog::visibleTo(Employee::where('name', $name)->first())->count(), $name);
        }
        $this->assertSame(['About Rex'], AuditLog::visibleTo($rex)->pluck('action')->all());
        $this->assertSame(['About Gary'], AuditLog::visibleTo($gary)->pluck('action')->all());
    }
}
