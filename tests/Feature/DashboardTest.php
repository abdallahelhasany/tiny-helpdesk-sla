<?php

namespace Tests\Feature;

use App\Actions\AddReply;
use App\Actions\AssignTicket;
use App\Actions\ResolveTicket;
use App\Models\User;
use App\Services\DashboardStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsHelpdesk;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use BuildsHelpdesk, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHelpdesk();
    }

    /** Three tickets, one agent: A is on time, B misses both targets, C is still waiting. */
    private function seedScenario(): User
    {
        $second = User::factory()->agent()->create(['name' => 'Second Agent']);

        $a = $this->openTicket('2026-12-07 09:00:00');
        app(AssignTicket::class)->handle($a, $this->admin, $this->agent);
        $this->travelTo($this->at('2026-12-07 10:00:00'));
        app(AddReply::class)->handle($a, $this->agent, 'Hello.');
        $this->travelTo($this->at('2026-12-07 12:00:00'));
        app(ResolveTicket::class)->handle($a, $this->agent);

        $b = $this->openTicket('2026-12-08 09:00:00');
        app(AssignTicket::class)->handle($b, $this->admin, $this->agent);
        $this->travelTo($this->at('2026-12-08 12:00:00'));
        app(AddReply::class)->handle($b, $this->agent, 'Sorry for the wait.');
        $this->travelTo($this->at('2026-12-08 17:00:00'));
        app(ResolveTicket::class)->handle($b, $this->agent);

        $c = $this->openTicket('2026-12-09 09:00:00');
        app(AssignTicket::class)->handle($c, $this->admin, $second);
        $this->travelTo($this->at('2026-12-09 09:10:00'));

        return $second;
    }

    public function test_breach_rate_and_average_times(): void
    {
        $this->seedScenario();

        $overview = app(DashboardStats::class)->overview();

        $this->assertSame(3, $overview['total']);
        $this->assertSame(1, $overview['open']);
        $this->assertSame(2, $overview['resolved']);
        $this->assertSame(1, $overview['breached']);
        $this->assertSame(33.3, $overview['breach_rate']);
        // Responses: A 1h, B 3h => 2h average. Resolutions: A 3h, B 8h => 5.5h average.
        $this->assertEquals(7200, $overview['avg_response']);
        $this->assertEquals(19800, $overview['avg_resolution']);
    }

    public function test_per_agent_stats_only_count_that_agents_tickets(): void
    {
        $second = $this->seedScenario();

        $rows = app(DashboardStats::class)->perAgent()->keyBy(fn ($r) => $r['agent']->id);

        $this->assertSame(2, $rows[$this->agent->id]['total']);
        $this->assertSame(1, $rows[$this->agent->id]['breached']);
        $this->assertSame(50.0, $rows[$this->agent->id]['breach_rate']);
        $this->assertEquals(7200, $rows[$this->agent->id]['avg_response']);
        $this->assertSame(1, $rows[$second->id]['total']);
        $this->assertSame(1, $rows[$second->id]['open']);
        $this->assertNull($rows[$second->id]['avg_response']);
        $this->assertSame(0, $rows[$this->admin->id]['total']);
    }

    public function test_an_empty_helpdesk_has_zero_rates_and_no_averages(): void
    {
        $overview = app(DashboardStats::class)->overview();

        $this->assertSame(0, $overview['total']);
        $this->assertSame(0.0, $overview['breach_rate']);
        $this->assertNull($overview['avg_response']);
        $this->assertNull($overview['avg_resolution']);
    }

    public function test_the_range_filter_limits_the_tickets_counted(): void
    {
        $this->seedScenario();
        $this->travelTo($this->at('2026-12-30 09:00:00'));

        $this->assertSame(0, app(DashboardStats::class)->overview(now()->subDays(7))['total']);
        $this->assertSame(3, app(DashboardStats::class)->overview(now()->subDays(30))['total']);
    }

    public function test_the_dashboard_page_renders_the_numbers_for_staff_only(): void
    {
        $this->seedScenario();

        $this->actingAs($this->agent)->get('/dashboard')
            ->assertOk()->assertSee('33.3%')->assertSee('Average first response')->assertSee('2h 00m')->assertSee('5h 30m')
            ->assertSee($this->agent->name)->assertSee('Per agent');
        $this->actingAs($this->agent)->get('/dashboard?range=7')->assertOk();
        $this->actingAs($this->agent)->get('/dashboard?range=bogus')->assertNotFound();
        $this->actingAs($this->customer)->get('/dashboard')->assertForbidden();
    }
}
