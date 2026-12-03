<?php

namespace Tests\Feature;

use App\Actions\AddReply;
use App\Actions\ChangeTicketPriority;
use App\Actions\ReopenTicket;
use App\Actions\ResolveTicket;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BuildsHelpdesk;
use Tests\TestCase;

class SlaClockTest extends TestCase
{
    use BuildsHelpdesk, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHelpdesk();
    }

    public function test_a_friday_evening_ticket_is_due_monday_not_saturday(): void
    {
        $ticket = $this->openTicket('2026-12-04 17:00:00');

        $this->assertSame('2026-12-07 11:00:00', $ticket->response_due_at->toDateTimeString());
        $this->assertSame('2026-12-07 17:00:00', $ticket->resolution_due_at->toDateTimeString());
        $this->assertSame('HD-'.str_pad((string) $ticket->id, 4, '0', STR_PAD_LEFT), $ticket->number);
    }

    public function test_targets_follow_the_priority_of_the_policy(): void
    {
        $urgent = $this->openTicket('2026-12-07 09:00:00', 'urgent');
        $low = $this->openTicket('2026-12-07 09:00:00', 'low');

        $this->assertSame('2026-12-07 10:00:00', $urgent->response_due_at->toDateTimeString());
        $this->assertSame('2026-12-07 13:00:00', $urgent->resolution_due_at->toDateTimeString());
        $this->assertSame('2026-12-07 17:00:00', $low->response_due_at->toDateTimeString());
        $this->assertSame(2400, $low->resolution_target_minutes);
    }

    public function test_an_agent_reply_stops_the_response_clock(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 10:00:00'));

        app(AddReply::class)->handle($ticket, $this->agent, 'Looking at it now.');
        $ticket->refresh();

        $this->assertSame('2026-12-07 10:00:00', $ticket->first_response_at->toDateTimeString());
        $this->assertSame(3600, $ticket->response_elapsed_seconds);
        $this->assertSame($this->agent->id, $ticket->first_responder_id);

        // Hours later the response clock has not moved and never breaches.
        $this->travelTo($this->at('2026-12-07 16:00:00'));
        app(\App\Services\SlaMonitor::class)->scan();
        $this->assertNull($ticket->refresh()->response_breached_at);
        $this->assertSame(3600, $ticket->response_elapsed_seconds);
    }

    public function test_customer_replies_and_internal_notes_do_not_stop_the_response_clock(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 09:30:00'));

        app(AddReply::class)->handle($ticket, $this->customer, 'Any news?');
        app(AddReply::class)->handle($ticket, $this->agent, 'Checking with the vendor.', true);

        $this->assertNull($ticket->refresh()->first_response_at);
    }

    public function test_only_staff_can_write_internal_notes(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(AddReply::class)->handle($ticket, $this->customer, 'sneaky', true);
    }

    public function test_resolving_stops_the_resolution_clock(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 12:00:00'));

        app(ResolveTicket::class)->handle($ticket, $this->agent);
        $ticket->refresh();

        $this->assertSame(Ticket::STATUS_RESOLVED, $ticket->status);
        $this->assertSame(3 * 3600, $ticket->resolution_consumed_seconds);
        $this->assertNull($ticket->resolution_started_at);
        $this->assertNull($ticket->resolution_due_at);

        $this->travelTo($this->at('2026-12-09 12:00:00'));
        $this->artisan('helpdesk:check-sla')->expectsOutputToContain('0 warnings, 0 breaches');
        $this->assertNull($ticket->refresh()->resolution_breached_at);
    }

    public function test_resolving_without_any_reply_also_closes_the_response_clock(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 09:45:00'));

        app(ResolveTicket::class)->handle($ticket, $this->agent);

        $this->assertSame(45 * 60, $ticket->refresh()->response_elapsed_seconds);
    }

    public function test_reopening_resumes_the_resolution_clock_instead_of_restarting_it(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 12:00:00'));
        app(ResolveTicket::class)->handle($ticket, $this->agent);

        // Resolved for a whole night and a day, then the customer writes back.
        $this->travelTo($this->at('2026-12-08 10:00:00'));
        app(AddReply::class)->handle($ticket, $this->customer, 'It is broken again.');
        $ticket->refresh();

        $this->assertSame(Ticket::STATUS_OPEN, $ticket->status);
        $this->assertSame(1, $ticket->reopened_count);
        $this->assertNull($ticket->resolved_at);
        $this->assertSame(3 * 3600, $ticket->resolution_consumed_seconds);
        // 8h target, 3h already used: 5h left from Tuesday 10:00, not 8h.
        $this->assertSame('2026-12-08 15:00:00', $ticket->resolution_due_at->toDateTimeString());

        $this->travelTo($this->at('2026-12-08 12:00:00'));
        $snapshot = app(\App\Services\SlaClock::class)->snapshot($ticket, 'resolution', now());
        $this->assertSame(5 * 3600, $snapshot['elapsed']);
        $this->assertSame(3 * 3600, $snapshot['remaining']);
    }

    public function test_a_second_reopen_keeps_accumulating(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 10:00:00'));
        app(ResolveTicket::class)->handle($ticket, $this->agent);
        $this->travelTo($this->at('2026-12-07 11:00:00'));
        app(ReopenTicket::class)->handle($ticket, $this->agent);
        $this->travelTo($this->at('2026-12-07 13:00:00'));
        app(ResolveTicket::class)->handle($ticket, $this->agent);

        $this->assertSame(3 * 3600, $ticket->refresh()->resolution_consumed_seconds);
        $this->assertSame(1, $ticket->reopened_count);
    }

    public function test_resolving_or_reopening_in_the_wrong_state_is_refused(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');

        try {
            app(ReopenTicket::class)->handle($ticket, $this->agent);
            $this->fail('Reopening an open ticket must fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('ticket', $e->errors());
        }

        app(ResolveTicket::class)->handle($ticket, $this->agent);
        $this->expectException(ValidationException::class);
        app(ResolveTicket::class)->handle($ticket, $this->agent);
    }

    public function test_a_breach_that_the_scheduler_has_not_seen_yet_is_recorded_when_the_ticket_is_resolved(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $this->travelTo($this->at('2026-12-07 17:00:00'));

        app(ResolveTicket::class)->handle($ticket, $this->agent);
        $ticket->refresh();

        $this->assertNotNull($ticket->response_breached_at);
        $this->assertNotNull($ticket->resolution_breached_at);
        $this->assertTrue($ticket->hasBreached());
        $this->assertSame('missed', app(\App\Services\SlaClock::class)->snapshot($ticket, 'resolution', now())['state']);
    }

    public function test_changing_the_priority_recalculates_the_due_times(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00', 'normal');
        $this->travelTo($this->at('2026-12-07 09:30:00'));

        app(ChangeTicketPriority::class)->handle($ticket, $this->agent, 'urgent');
        $ticket->refresh();

        $this->assertSame(60, $ticket->response_target_minutes);
        $this->assertSame('2026-12-07 10:00:00', $ticket->response_due_at->toDateTimeString());
        $this->assertSame('2026-12-07 13:00:00', $ticket->resolution_due_at->toDateTimeString());
        $this->assertDatabaseHas('ticket_events', ['ticket_id' => $ticket->id, 'type' => 'priority_changed']);
    }

    public function test_lowering_the_priority_clears_a_warning_that_no_longer_applies(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00', 'normal');
        $this->travelTo($this->at('2026-12-07 10:45:00'));
        app(\App\Services\SlaMonitor::class)->scan();
        $this->assertNotNull($ticket->refresh()->response_warned_at);

        app(ChangeTicketPriority::class)->handle($ticket, $this->agent, 'low');

        $this->assertNull($ticket->refresh()->response_warned_at);
    }

    public function test_a_policy_with_a_sunday_to_thursday_week_and_cairo_hours(): void
    {
        $this->policy->update(['timezone' => 'Africa/Cairo', 'business_days' => [7, 1, 2, 3, 4]]);

        // Thursday 2026-12-03 16:00 Cairo = 14:00 UTC; 2h response: 1h Thursday, 1h Sunday.
        $ticket = $this->openTicket('2026-12-03 14:00:00');

        $this->assertSame('2026-12-06 08:00:00', $ticket->response_due_at->toDateTimeString());
    }
}
