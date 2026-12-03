<?php

namespace App\Actions;

use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\SlaClock;
use App\Services\SlaMonitor;
use App\Support\Duration;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResolveTicket
{
    public function __construct(private readonly SlaClock $clock, private readonly SlaMonitor $monitor) {}

    public function handle(Ticket $ticket, User $actor, ?CarbonInterface $at = null): Ticket
    {
        $at ??= now();

        return DB::transaction(function () use ($ticket, $actor, $at) {
            $ticket->refresh()->loadMissing('policy');
            if ($ticket->status !== Ticket::STATUS_OPEN) {
                throw ValidationException::withMessages(['ticket' => 'This ticket is already resolved.']);
            }

            // Mark any breach that the scheduler has not seen yet before the clocks stop.
            $this->monitor->checkTicket($ticket, $at, false);

            if ($ticket->first_response_at === null) {
                $this->clock->stopResponse($ticket, $at);
                $ticket->first_responder_id = $actor->id;
            }
            $this->clock->stopResolution($ticket, $at);
            $ticket->status = Ticket::STATUS_RESOLVED;
            $ticket->resolved_at = $at;
            $ticket->save();

            $event = new TicketEvent([
                'ticket_id' => $ticket->id,
                'user_id' => $actor->id,
                'type' => 'resolved',
                'detail' => 'Resolved after '.Duration::short($ticket->resolution_consumed_seconds).' of working time'
                    .($ticket->resolution_breached_at ? ' (target missed).' : '.'),
            ]);
            $event->created_at = $at;
            $event->updated_at = $at;
            $event->save();

            return $ticket;
        });
    }
}
