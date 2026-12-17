<?php

namespace Tests;

use App\Models\Employee;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Sign in as one of the demo people (seeded by DemoCompanySeeder). */
    protected function signInAs(string $name): Employee
    {
        $emp = Employee::where('name', $name)->firstOrFail();
        $this->actingAs($emp->user);

        return $emp;
    }
}
