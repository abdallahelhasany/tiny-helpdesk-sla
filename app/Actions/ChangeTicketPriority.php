<?php

namespace App\Actions;

use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Services\SlaClock;
use Illuminate\Support\Facades\DB;

class ChangeTicketPriority
{
    public function __construct(private readonly SlaClock $clock) {}

    public function handle(Ticket $ticket, User $actor, string $priority): Ticket
    {
        return DB::transaction(function () use ($ticket, $actor, $priority) {
            $ticket->refresh()->load('policy.targets');
            if ($ticket->priority === $priority) {
                return $ticket;
            }
            $target = $ticket->policy->targetFor($priority);
            $from = $ticket->priority;

            $ticket->priority = $priority;
            $ticket->response_target_minutes = $target->response_minutes;
            $ticket->resolution_target_minutes = $target->resolution_minutes;
            $this->clock->recalculate($ticket, now());
            $ticket->save();

            TicketEvent::create([
                'ticket_id' => $ticket->id,
                'user_id' => $actor->id,
                'type' => 'priority_changed',
                'detail' => sprintf('Priority %s to %s. Targets recalculated from the original clock start.', $from, $priority),
            ]);

            return $ticket;
        });
    }
}
