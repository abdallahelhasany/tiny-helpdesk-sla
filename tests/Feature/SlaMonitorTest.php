<?php

namespace Tests\Feature;

use App\Events\SlaBreached;
use App\Events\SlaWarningReached;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\SlaAlert;
use App\Services\SlaMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsHelpdesk;
use Tests\TestCase;

class SlaMonitorTest extends TestCase
{
    use BuildsHelpdesk, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHelpdesk();
    }

    public function test_nothing_fires_while_the_ticket_is_comfortably_inside_its_targets(): void
    {
        Event::fake([SlaWarningReached::class, SlaBreached::class]);
        $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 10:30:00')); // 75% of the 2h response target

        $result = app(SlaMonitor::class)->scan();

        $this->assertSame(['checked' => 1, 'warnings' => 0, 'breaches' => 0], $result);
        Event::assertNothingDispatched();
    }

    public function test_the_warning_threshold_fires_once(): void
    {
        Event::fake([SlaWarningReached::class, SlaBreached::class]);
        $ticket = $this->openTicket('2026-12-07 09:00:00');

        $this->travelTo($this->at('2026-12-07 10:40:00')); // 100 of 120 minutes = 83%
        $first = app(SlaMonitor::class)->scan();
        $this->travelTo($this->at('2026-12-07 10:50:00'));
        $second = app(SlaMonitor::class)->scan();

        $this->assertSame(1, $first['warnings']);
        $this->assertSame(0, $second['warnings']);
        Event::assertDispatchedTimes(SlaWarningReached::class, 1);
        Event::assertDispatched(SlaWarningReached::class, fn ($e) => $e->ticket->is($ticket) && $e->clock === 'response' && $e->percent >= 80);
        Event::assertNotDispatched(SlaBreached::class);
        $this->assertSame(1, $ticket->events()->where('type', 'response_warning')->count());
    }

    public function test_a_breach_fires_once_and_is_not_repeated_on_later_scans(): void
    {
        Event::fake([SlaWarningReached::class, SlaBreached::class]);
        $ticket = $this->openTicket('2026-12-07 09:00:00');

        $this->travelTo($this->at('2026-12-07 10:45:00'));
        app(SlaMonitor::class)->scan(); // warning
        $this->travelTo($this->at('2026-12-07 11:05:00'));
        $breach = app(SlaMonitor::class)->scan();
        $this->travelTo($this->at('2026-12-07 12:00:00'));
        $again = app(SlaMonitor::class)->scan();

        $this->assertSame(1, $breach['breaches']);
        $this->assertSame(0, $again['breaches']);
        Event::assertDispatchedTimes(SlaBreached::class, 1);
        Event::assertDispatchedTimes(SlaWarningReached::class, 1);
        $this->assertNotNull($ticket->refresh()->response_breached_at);
        $this->assertNull($ticket->resolution_breached_at);
    }

    public function test_a_late_scan_goes_straight_to_breach_without_a_stale_warning(): void
    {
        Event::fake([SlaWarningReached::class, SlaBreached::class]);
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 12:00:00'));

        app(SlaMonitor::class)->scan();

        Event::assertNotDispatched(SlaWarningReached::class, fn ($e) => $e->clock === 'response');
        Event::assertDispatched(SlaBreached::class, fn ($e) => $e->clock === 'response');
        $this->assertNotNull($ticket->refresh()->response_warned_at);
    }

    public function test_the_two_clocks_are_tracked_independently(): void
    {
        Event::fake([SlaWarningReached::class, SlaBreached::class]);
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 09:30:00'));
        app(\App\Actions\AddReply::class)->handle($ticket, $this->agent, 'On it.');

        $this->travelTo($this->at('2026-12-07 15:30:00')); // 6.5h of 8h resolution = 81%
        $result = app(SlaMonitor::class)->scan();

        $this->assertSame(1, $result['warnings']);
        Event::assertDispatched(SlaWarningReached::class, fn ($e) => $e->clock === 'resolution');
        Event::assertNotDispatched(SlaWarningReached::class, fn ($e) => $e->clock === 'response');
        $this->assertNull($ticket->refresh()->response_warned_at);
    }

    public function test_the_clock_does_not_run_overnight_or_over_the_weekend(): void
    {
        Event::fake([SlaWarningReached::class, SlaBreached::class]);
        $this->openTicket('2026-12-04 16:00:00'); // one working hour before the weekend

        $this->travelTo($this->at('2026-12-06 12:00:00')); // Sunday noon
        $weekend = app(SlaMonitor::class)->scan();
        $this->travelTo($this->at('2026-12-07 09:30:00')); // 1.5h of 2h = 75%
        $monday = app(SlaMonitor::class)->scan();
        $this->travelTo($this->at('2026-12-07 10:00:00')); // exactly 2h
        $due = app(SlaMonitor::class)->scan();

        $this->assertSame(0, $weekend['warnings'] + $weekend['breaches']);
        $this->assertSame(0, $monday['warnings'] + $monday['breaches']);
        $this->assertSame(1, $due['breaches']);
    }

    public function test_resolved_tickets_are_never_scanned_for_resolution_breach(): void
    {
        Event::fake([SlaWarningReached::class, SlaBreached::class]);
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 09:20:00'));
        app(\App\Actions\ResolveTicket::class)->handle($ticket, $this->agent);

        $this->travelTo($this->at('2026-12-10 12:00:00'));
        $result = app(SlaMonitor::class)->scan();

        $this->assertSame(0, $result['checked']);
        Event::assertNothingDispatched();
    }

    public function test_alerts_go_to_the_assignee(): void
    {
        Notification::fake();
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $ticket->update(['assignee_id' => $this->agent->id]);

        $this->travelTo($this->at('2026-12-07 10:45:00'));
        app(SlaMonitor::class)->scan();
        $this->travelTo($this->at('2026-12-07 11:10:00'));
        app(SlaMonitor::class)->scan();

        Notification::assertSentToTimes($this->agent, SlaAlert::class, 2);
        Notification::assertNotSentTo($this->admin, SlaAlert::class);
    }

    public function test_unassigned_tickets_alert_the_admins(): void
    {
        Notification::fake();
        $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 11:10:00'));

        app(SlaMonitor::class)->scan();

        Notification::assertSentTo($this->admin, SlaAlert::class, fn (SlaAlert $n) => $n->breached && $n->clock === 'response');
        Notification::assertNotSentTo($this->agent, SlaAlert::class);
    }

    public function test_the_alert_mail_names_the_ticket_and_the_clock(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $mail = (new SlaAlert($ticket, 'resolution', true))->toMail(new User);

        $this->assertStringContainsString($ticket->number, $mail->subject);
        $this->assertStringContainsString('Resolution breached', $mail->subject);
    }

    public function test_the_scan_command_reports_and_is_scheduled_every_minute(): void
    {
        $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 10:45:00'));

        $this->artisan('helpdesk:check-sla')->expectsOutputToContain('Checked 1 open tickets: 1 warnings, 0 breaches.')->assertSuccessful();

        $scheduled = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command, 'helpdesk:check-sla'));
        $this->assertNotNull($scheduled);
        $this->assertSame('* * * * *', $scheduled->expression);
    }

    public function test_a_ticket_with_no_activity_still_gets_exactly_the_events_it_earned(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 17:00:00'));

        app(SlaMonitor::class)->scan();
        app(SlaMonitor::class)->scan();
        $types = $ticket->events()->pluck('type')->all();

        $this->assertSame(['created', 'response_breached', 'resolution_breached'], $types);
        $this->assertSame(Ticket::STATUS_OPEN, $ticket->refresh()->status);
    }

    public function test_answering_a_ticket_inside_the_warning_zone_does_not_raise_a_pointless_warning(): void
    {
        Event::fake([SlaWarningReached::class, SlaBreached::class]);
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 10:50:00')); // 91% of the response target, scheduler has not run yet

        app(\App\Actions\AddReply::class)->handle($ticket, $this->agent, 'Here now.');

        Event::assertNothingDispatched();
        $this->assertNull($ticket->refresh()->response_warned_at);
        $this->assertNull($ticket->response_breached_at);
    }
}
