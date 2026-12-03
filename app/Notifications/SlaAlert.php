<?php

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SlaAlert extends Notification
{
    public function __construct(public Ticket $ticket, public string $clock, public bool $breached) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $label = $this->clock === 'response' ? 'first response' : 'resolution';
        $verb = $this->breached ? 'has breached its' : 'is close to its';

        return (new MailMessage)
            ->subject(sprintf('[%s] %s %s SLA', $this->ticket->number, ucfirst($label), $this->breached ? 'breached' : 'at risk'))
            ->line(sprintf('Ticket %s "%s" %s %s SLA target.', $this->ticket->number, $this->ticket->subject, $verb, $label))
            ->line('Priority: '.ucfirst($this->ticket->priority))
            ->action('Open ticket', route('tickets.show', $this->ticket));
    }
}
