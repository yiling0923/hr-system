<?php

namespace Tests\Feature;

use Database\Seeders\DemoCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrgChartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCompanySeeder::class);
    }

    public function test_everyone_can_see_the_org_chart(): void
    {
        $this->signInAs('Rex');

        $this->get('/org-chart')->assertOk()->assertSee('Ah Fa')->assertSee('Leon Ong')->assertSee('Back End')->assertSee('51 people');
    }

    public function test_names_are_links_only_where_the_viewer_may_open_the_profile(): void
    {
        $this->signInAs('Rex');
        $html = $this->get('/org-chart')->getContent();

        // a click opens the side drawer for everyone; the drawer itself decides how much it shows
        $this->assertStringContainsString("code: 'LN-011'", $html);
        $this->assertStringContainsString("code: 'LN-001'", $html);
        $this->assertStringNotContainsString('/people/LN-001"', $html);

        $this->signInAs('Ellie');
        $this->assertStringContainsString("code: 'LN-001'", $this->get('/org-chart')->getContent());
    }

    public function test_the_org_chart_does_not_show_salary_or_ic(): void
    {
        $this->signInAs('Ellie');

        $this->get('/org-chart')->assertDontSee('790407')->assertDontSee('RM ');
    }

    public function test_a_department_without_a_head_says_so(): void
    {
        $this->signInAs('Ellie');

        $this->get('/org-chart')->assertSee('No head');   // Admin has no head
    }
}
