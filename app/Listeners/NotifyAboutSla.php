<?php

namespace App\Listeners;

use App\Events\SlaBreached;
use App\Events\SlaWarningReached;
use App\Models\User;
use App\Notifications\SlaAlert;
use Illuminate\Support\Facades\Notification;

/** Mails the assignee, or every admin when the ticket has nobody on it yet. */
class NotifyAboutSla
{
    public function notify(SlaWarningReached|SlaBreached $event): void
    {
        $ticket = $event->ticket;
        $recipients = $ticket->assignee_id
            ? collect([$ticket->assignee])
            : User::query()->where('role', User::ROLE_ADMIN)->get();

        Notification::send($recipients, new SlaAlert($ticket, $event->clock, $event instanceof SlaBreached));
    }
}
