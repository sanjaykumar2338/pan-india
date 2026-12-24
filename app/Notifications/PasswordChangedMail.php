<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordChangedMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array { return ['mail']; }

    public function toMail(object $notifiable): MailMessage
    {
        $account = $notifiable->notificationAccount();
        $email = $account->notificationEmail();

        return (new MailMessage)->subject('Your ZUPOMNI password was changed')->view('emails.account', [
            'heading' => 'Password changed',
            'name' => $account->name,
            'email' => $email,
            'messageText' => 'Your ZUPOMNI password was changed successfully. If you did not make this change, contact support immediately.',
            'actionText' => 'Sign in',
            'actionUrl' => $account->loginUrl(),
        ]);
    }
}
