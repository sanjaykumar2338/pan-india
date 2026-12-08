<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MasterWalletLow extends Notification
{
    use Queueable;

    public function __construct(public string $provider, public int $balancePaise, public int $thresholdPaise) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->provider.' recorded master wallet below threshold')
            ->line('The manually recorded '.$this->provider.' master wallet balance is ₹'.number_format($this->balancePaise / 100, 2).'.')
            ->line('Alert threshold: ₹'.number_format($this->thresholdPaise / 100, 2).'. Verify the actual balance in Delhivery One.');
    }
}
