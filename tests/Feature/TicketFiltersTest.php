<?php

namespace Tests\Feature;

use App\Actions\AssignTicket;
use App\Actions\ResolveTicket;
use App\Models\Ticket;
use App\Services\SlaMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsHelpdesk;
use Tests\TestCase;

class TicketFiltersTest extends TestCase
{
    use BuildsHelpdesk, RefreshDatabase;

    private Ticket $urgentBreached;

    private Ticket $normalAtRisk;

    private Ticket $lowResolved;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHelpdesk();

        $this->urgentBreached = $this->openTicket('2026-12-07 09:00:00', 'urgent');
        $this->normalAtRisk = $this->openTicket('2026-12-07 09:50:00', 'normal');
        $this->lowResolved = $this->openTicket('2026-12-07 09:55:00', 'low');
        app(AssignTicket::class)->handle($this->normalAtRisk, $this->admin, $this->agent);
        $this->travelTo($this->at('2026-12-07 10:10:00'));
        app(ResolveTicket::class)->handle($this->lowResolved, $this->agent);
        $this->travelTo($this->at('2026-12-07 11:35:00'));
        app(SlaMonitor::class)->scan();
        $this->normalAtRisk->refresh();
    }

    private function listed(string $query): array
    {
        $html = $this->actingAs($this->agent)->get('/tickets'.$query)->assertOk()->getContent();

        return array_values(array_filter(
            [$this->urgentBreached, $this->normalAtRisk, $this->lowResolved],
            fn (Ticket $t) => str_contains($html, '<strong>'.$t->number.'</strong>'),
        ));
    }

    private function numbers(array $tickets): array
    {
        return array_map(fn (Ticket $t) => $t->number, $tickets);
    }

    public function test_state_filter(): void
    {
        $this->assertSame([$this->lowResolved->number], $this->numbers($this->listed('?status=resolved')));
        $this->assertEqualsCanonicalizing(
            [$this->urgentBreached->number, $this->normalAtRisk->number],
            $this->numbers($this->listed('?status=open')),
        );
    }

    public function test_priority_filter(): void
    {
        $this->assertSame([$this->urgentBreached->number], $this->numbers($this->listed('?priority=urgent')));
        $this->assertSame([$this->normalAtRisk->number], $this->numbers($this->listed('?priority=normal')));
    }

    public function test_sla_filter(): void
    {
        $this->assertTrue($this->urgentBreached->refresh()->hasBreached());
        $this->assertSame([$this->urgentBreached->number], $this->numbers($this->listed('?sla=breached')));
        $this->assertSame([$this->normalAtRisk->number], $this->numbers($this->listed('?sla=at_risk')));
    }

    public function test_assignee_filter(): void
    {
        $this->assertSame([$this->normalAtRisk->number], $this->numbers($this->listed('?assignee='.$this->agent->id)));
        $this->assertSame([$this->normalAtRisk->number], $this->numbers($this->listed('?assignee=me')));
        $this->assertEqualsCanonicalizing(
            [$this->urgentBreached->number, $this->lowResolved->number],
            $this->numbers($this->listed('?assignee=unassigned')),
        );
    }

    public function test_filters_combine_and_search_works(): void
    {
        $this->assertSame([], $this->listed('?status=resolved&priority=urgent'));
        $this->assertSame([$this->lowResolved->number], $this->numbers($this->listed('?q='.$this->lowResolved->number)));
        $this->assertCount(3, $this->listed('?q=Printer'));
    }

    public function test_invalid_filter_values_are_rejected(): void
    {
        $this->actingAs($this->agent)->get('/tickets?status=archived')->assertSessionHasErrors('status');
        $this->actingAs($this->agent)->get('/tickets?priority=critical')->assertSessionHasErrors('priority');
    }

    public function test_open_tickets_come_first_ordered_by_what_is_due_soonest(): void
    {
        $html = $this->actingAs($this->agent)->get('/tickets')->getContent();

        $this->assertLessThan(strpos($html, $this->normalAtRisk->number), strpos($html, $this->urgentBreached->number));
        $this->assertLessThan(strpos($html, $this->lowResolved->number), strpos($html, $this->normalAtRisk->number));
    }

    public function test_customers_cannot_use_the_sla_filter_to_peek(): void
    {
        $this->actingAs($this->customer)->get('/tickets?sla=breached')->assertOk();
        $html = $this->actingAs($this->customer)->get('/tickets?sla=breached')->getContent();
        $this->assertStringContainsString($this->urgentBreached->number, $html);
        $this->assertStringContainsString($this->lowResolved->number, $html);
    }
}
