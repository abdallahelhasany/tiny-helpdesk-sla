<?php

namespace App\Actions;

use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketReply;
use App\Models\User;
use App\Services\SlaClock;
use App\Services\SlaMonitor;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class AddReply
{
    public function __construct(
        private readonly SlaClock $clock,
        private readonly SlaMonitor $monitor,
        private readonly ReopenTicket $reopen,
    ) {}

    public function handle(Ticket $ticket, User $author, string $body, bool $internal = false, ?CarbonInterface $at = null): TicketReply
    {
        if ($internal && ! $author->isStaff()) {
            throw new AuthorizationException('Only staff can write internal notes.');
        }
        $at ??= now();

        return DB::transaction(function () use ($ticket, $author, $body, $internal, $at) {
            $ticket->refresh()->loadMissing('policy');

            $reply = new TicketReply([
                'ticket_id' => $ticket->id,
                'user_id' => $author->id,
                'body' => $body,
                'is_internal' => $internal,
            ]);
            $reply->created_at = $at;
            $reply->updated_at = $at;
            $reply->save();

            $this->event($ticket, $author, $internal ? 'note' : 'reply', null, $at);

            if ($author->isStaff() && ! $internal && $ticket->first_response_at === null) {
                // Record a breach that has not been scanned yet, then stop the response clock.
                $this->monitor->checkTicket($ticket, $at, false);
                $this->clock->stopResponse($ticket, $at);
                $ticket->first_responder_id = $author->id;
                $ticket->save();
                $this->event($ticket, $author, 'first_response', 'Response clock stopped after '.\App\Support\Duration::short($ticket->response_elapsed_seconds).' of working time.', $at);
            }

            if (! $author->isStaff() && $ticket->status === Ticket::STATUS_RESOLVED) {
                $this->reopen->handle($ticket, $author, $at);
            }

            return $reply;
        });
    }

    private function event(Ticket $ticket, User $actor, string $type, ?string $detail, CarbonInterface $at): void
    {
        $event = new TicketEvent(['ticket_id' => $ticket->id, 'user_id' => $actor->id, 'type' => $type, 'detail' => $detail]);
        $event->created_at = $at;
        $event->updated_at = $at;
        $event->save();
    }
}
