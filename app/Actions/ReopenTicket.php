<?php

namespace App\Actions;

use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\SlaClock;
use App\Support\Duration;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReopenTicket
{
    public function __construct(private readonly SlaClock $clock) {}

    public function handle(Ticket $ticket, User $actor, ?CarbonInterface $at = null): Ticket
    {
        $at ??= now();

        return DB::transaction(function () use ($ticket, $actor, $at) {
            $ticket->refresh()->loadMissing('policy');
            if ($ticket->status !== Ticket::STATUS_RESOLVED) {
                throw ValidationException::withMessages(['ticket' => 'Only a resolved ticket can be reopened.']);
            }

            $ticket->status = Ticket::STATUS_OPEN;
            $ticket->resolved_at = null;
            $ticket->reopened_count++;
            $this->clock->resumeResolution($ticket, $at);
            $ticket->save();

            $event = new TicketEvent([
                'ticket_id' => $ticket->id,
                'user_id' => $actor->id,
                'type' => 'reopened',
                'detail' => 'Resolution clock resumed with '.Duration::short($ticket->resolution_consumed_seconds).' already used.',
            ]);
            $event->created_at = $at;
            $event->updated_at = $at;
            $event->save();

            return $ticket;
        });
    }
}
