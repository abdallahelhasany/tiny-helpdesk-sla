<?php

namespace App\Actions;

use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AssignTicket
{
    public function handle(Ticket $ticket, User $actor, ?User $assignee): Ticket
    {
        return DB::transaction(function () use ($ticket, $actor, $assignee) {
            $ticket->update(['assignee_id' => $assignee?->id]);
            TicketEvent::create([
                'ticket_id' => $ticket->id,
                'user_id' => $actor->id,
                'type' => 'assigned',
                'detail' => $assignee ? 'Assigned to '.$assignee->name : 'Unassigned',
            ]);

            return $ticket;
        });
    }
}
