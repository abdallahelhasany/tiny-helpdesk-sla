<?php

namespace App\Actions;

use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketReply;
use App\Models\User;
use App\Services\SlaClock;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OpenTicket
{
    public function __construct(private readonly SlaClock $clock) {}

    /** @param array{subject: string, body: string, priority: string} $data */
    public function handle(User $requester, array $data, ?CarbonInterface $at = null, ?User $openedBy = null): Ticket
    {
        $at ??= now();

        return DB::transaction(function () use ($requester, $data, $at, $openedBy) {
            $policy = SlaPolicy::default()->load('targets');
            $target = $policy->targetFor($data['priority']);

            $ticket = new Ticket([
                'number' => 'tmp-'.Str::uuid(),
                'subject' => $data['subject'],
                'requester_id' => $requester->id,
                'sla_policy_id' => $policy->id,
                'priority' => $data['priority'],
                'status' => Ticket::STATUS_OPEN,
                'response_target_minutes' => $target->response_minutes,
                'resolution_target_minutes' => $target->resolution_minutes,
            ]);
            $ticket->created_at = $at;
            $ticket->updated_at = $at;
            $ticket->setRelation('policy', $policy);
            $this->clock->start($ticket, $at);
            $ticket->save();

            $ticket->number = sprintf('HD-%04d', $ticket->id);
            $ticket->save();

            $reply = new TicketReply([
                'ticket_id' => $ticket->id,
                'user_id' => $requester->id,
                'body' => $data['body'],
                'is_internal' => false,
            ]);
            $reply->created_at = $at;
            $reply->updated_at = $at;
            $reply->save();

            $event = new TicketEvent([
                'ticket_id' => $ticket->id,
                'user_id' => ($openedBy ?? $requester)->id,
                'type' => 'created',
                'detail' => sprintf(
                    'Opened as %s. Response due %s, resolution due %s.',
                    $ticket->priority,
                    $ticket->response_due_at->setTimezone($policy->timezone)->format('D j M H:i'),
                    $ticket->resolution_due_at->setTimezone($policy->timezone)->format('D j M H:i'),
                ),
            ]);
            $event->created_at = $at;
            $event->updated_at = $at;
            $event->save();

            return $ticket->refresh();
        });
    }
}
