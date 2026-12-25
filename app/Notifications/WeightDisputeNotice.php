<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WeightDisputeNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $reference, public string $event) {}

    public function via(object $notifiable): array { return ['mail']; }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('ZUPOMNI weight adjustment '.$this->event)
            ->line('Weight adjustment '.$this->reference.' is '.$this->event.'.')
            ->action('View shipments', $notifiable->role === 'agent' ? route('agent.shipments') : route('admin.parcels'));
    }
}
