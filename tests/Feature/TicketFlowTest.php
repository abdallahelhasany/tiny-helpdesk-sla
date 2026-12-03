<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use App\Services\SlaMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsHelpdesk;
use Tests\TestCase;

class TicketFlowTest extends TestCase
{
    use BuildsHelpdesk, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHelpdesk();
    }

    public function test_a_ticket_walks_through_its_whole_lifecycle(): void
    {
        $this->travelTo($this->at('2026-12-07 09:00:00'));
        $this->actingAs($this->customer)->post('/tickets', [
            'subject' => 'VPN drops every ten minutes',
            'body' => 'Happens on the office wifi only.',
            'priority' => 'normal',
        ])->assertRedirect();
        $ticket = Ticket::firstOrFail();
        $this->assertSame(Ticket::STATUS_OPEN, $ticket->status);
        $this->assertSame($this->customer->id, $ticket->requester_id);
        $this->assertSame('2026-12-07 11:00:00', $ticket->response_due_at->toDateTimeString());

        // Assigned to an agent.
        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/assign", ['assignee_id' => $this->agent->id])->assertRedirect();
        $this->assertSame($this->agent->id, $ticket->refresh()->assignee_id);

        // Warning at 80% of the response target.
        $this->travelTo($this->at('2026-12-07 10:40:00'));
        app(SlaMonitor::class)->scan();
        $this->assertNotNull($ticket->refresh()->response_warned_at);
        $this->assertNull($ticket->response_breached_at);

        // First agent reply stops the response clock inside the target.
        $this->travelTo($this->at('2026-12-07 10:50:00'));
        $this->actingAs($this->agent)->post("/tickets/{$ticket->id}/replies", ['body' => 'Can you send the VPN log?'])->assertRedirect();
        $ticket->refresh();
        $this->assertSame(110 * 60, $ticket->response_elapsed_seconds);
        $this->assertNull($ticket->response_breached_at);

        // Customer answers, still open, nothing reopened.
        $this->travelTo($this->at('2026-12-07 11:30:00'));
        $this->actingAs($this->customer)->post("/tickets/{$ticket->id}/replies", ['body' => 'Log attached.'])->assertRedirect();
        $this->assertSame(0, $ticket->refresh()->reopened_count);

        // Resolved.
        $this->travelTo($this->at('2026-12-07 14:00:00'));
        $this->actingAs($this->agent)->post("/tickets/{$ticket->id}/resolve")->assertRedirect();
        $ticket->refresh();
        $this->assertSame(Ticket::STATUS_RESOLVED, $ticket->status);
        $this->assertSame(5 * 3600, $ticket->resolution_consumed_seconds);

        // Customer writes back the next morning: reopened, clock resumes with 3h left.
        $this->travelTo($this->at('2026-12-08 09:30:00'));
        $this->actingAs($this->customer)->post("/tickets/{$ticket->id}/replies", ['body' => 'Dropped again.'])->assertRedirect();
        $ticket->refresh();
        $this->assertSame(Ticket::STATUS_OPEN, $ticket->status);
        $this->assertSame(1, $ticket->reopened_count);
        $this->assertSame('2026-12-08 12:30:00', $ticket->resolution_due_at->toDateTimeString());

        // Resolved a second time.
        $this->travelTo($this->at('2026-12-08 11:00:00'));
        $this->actingAs($this->agent)->post("/tickets/{$ticket->id}/resolve")->assertRedirect();
        $ticket->refresh();
        $this->assertSame(Ticket::STATUS_RESOLVED, $ticket->status);
        $this->assertSame(5 * 3600 + 90 * 60, $ticket->resolution_consumed_seconds);
        $this->assertFalse($ticket->hasBreached());

        $this->assertSame(
            ['created', 'assigned', 'response_warning', 'reply', 'first_response', 'reply', 'resolved', 'reply', 'reopened', 'resolved'],
            $ticket->events()->pluck('type')->all(),
        );
    }

    public function test_internal_notes_are_invisible_to_the_customer(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $this->actingAs($this->agent)->post("/tickets/{$ticket->id}/replies", ['body' => 'Secret: customer is on a trial plan.', 'internal' => '1'])->assertRedirect();
        $this->actingAs($this->agent)->post("/tickets/{$ticket->id}/replies", ['body' => 'We are looking into it.'])->assertRedirect();

        $this->actingAs($this->customer)->get("/tickets/{$ticket->id}")
            ->assertOk()
            ->assertSee('We are looking into it.')
            ->assertDontSee('Secret: customer is on a trial plan.')
            ->assertDontSee('Internal note')
            ->assertDontSee('Timeline');

        $this->actingAs($this->agent)->get("/tickets/{$ticket->id}")
            ->assertSee('Secret: customer is on a trial plan.')
            ->assertSee('Internal note');
    }

    public function test_a_customer_cannot_post_an_internal_note_or_resolve(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');

        $this->actingAs($this->customer)->post("/tickets/{$ticket->id}/replies", ['body' => 'hello', 'internal' => '1'])->assertForbidden();
        $this->actingAs($this->customer)->post("/tickets/{$ticket->id}/resolve")->assertForbidden();
        $this->actingAs($this->customer)->post("/tickets/{$ticket->id}/assign", ['assignee_id' => $this->agent->id])->assertForbidden();
        $this->actingAs($this->customer)->post("/tickets/{$ticket->id}/priority", ['priority' => 'urgent'])->assertForbidden();
        $this->assertSame(0, $ticket->replies()->where('is_internal', true)->count());
    }

    public function test_customers_only_see_their_own_tickets(): void
    {
        $mine = $this->openTicket('2026-12-07 09:00:00');
        $other = User::factory()->create();
        $theirs = $this->openTicket('2026-12-07 09:05:00', 'normal', $other);

        $this->actingAs($this->customer)->get('/tickets')->assertSee($mine->number)->assertDontSee($theirs->number);
        $this->actingAs($this->customer)->get("/tickets/{$theirs->id}")->assertForbidden();
        $this->actingAs($this->customer)->post("/tickets/{$theirs->id}/replies", ['body' => 'let me in'])->assertForbidden();
    }

    public function test_customers_do_not_see_sla_clocks(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');

        $this->actingAs($this->customer)->get("/tickets/{$ticket->id}")->assertDontSee('First response')->assertDontSee('At risk');
        $this->actingAs($this->customer)->get('/tickets')->assertDontSee('Resolution');
    }

    public function test_the_ticket_page_shows_remaining_time_and_colour_state(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');

        $this->travelTo($this->at('2026-12-07 09:30:00'));
        $this->actingAs($this->agent)->get("/tickets/{$ticket->id}")->assertSee('1h 30m left')->assertSee('On track')->assertSee('class="clock ok"', false);

        $this->travelTo($this->at('2026-12-07 10:45:00'));
        $this->actingAs($this->agent)->get("/tickets/{$ticket->id}")->assertSee('15m left')->assertSee('At risk')->assertSee('class="clock warning"', false);

        $this->travelTo($this->at('2026-12-07 11:30:00'));
        $this->actingAs($this->agent)->get("/tickets/{$ticket->id}")->assertSee('Overdue by 30m')->assertSee('Breached')->assertSee('class="clock breached"', false);
    }

    public function test_the_new_ticket_form_validates_input(): void
    {
        $this->actingAs($this->customer)->post('/tickets', ['subject' => 'x', 'body' => '', 'priority' => 'asap'])
            ->assertSessionHasErrors(['subject', 'body', 'priority']);
        $this->assertSame(0, Ticket::count());
    }

    public function test_staff_must_pick_a_customer_when_opening_a_ticket(): void
    {
        $payload = ['subject' => 'Opened by phone', 'body' => 'Customer called about billing.', 'priority' => 'high'];

        $this->actingAs($this->agent)->post('/tickets', $payload)->assertSessionHasErrors('requester_id');
        $this->actingAs($this->agent)->post('/tickets', $payload + ['requester_id' => $this->agent->id])->assertSessionHasErrors('requester_id');
        $this->actingAs($this->agent)->post('/tickets', $payload + ['requester_id' => $this->customer->id])->assertRedirect();

        $this->assertSame($this->customer->id, Ticket::firstOrFail()->requester_id);
    }

    public function test_assigning_to_a_customer_is_rejected(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');

        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/assign", ['assignee_id' => $this->customer->id])->assertSessionHasErrors('assignee_id');
        $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/assign", ['assignee_id' => ''])->assertRedirect();
        $this->assertNull($ticket->refresh()->assignee_id);
    }

    public function test_guests_are_sent_to_login_and_login_works(): void
    {
        $this->get('/tickets')->assertRedirect('/login');
        $this->post('/login', ['email' => $this->agent->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $this->agent->email, 'password' => 'secret-pass-123'])->assertRedirect('/tickets');
        $this->assertAuthenticatedAs($this->agent);
        $this->get('/')->assertRedirect('/dashboard');
        $this->post('/logout')->assertRedirect('/login');
    }

    public function test_themed_error_pages_render(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('Page not found')->assertSee('Abdallah Elhasany | عبدالله الحسني');
        $this->actingAs($this->customer)->get('/dashboard')->assertForbidden()->assertSee('Not allowed');
    }
}
