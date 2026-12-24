<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WelcomeMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array { return ['mail']; }

    public function toMail(object $notifiable): MailMessage
    {
        $account = $notifiable->notificationAccount();
        $email = $account->notificationEmail();

        return (new MailMessage)->subject('Welcome to ZUPOMNI')->view('emails.account', [
            'heading' => 'Welcome to ZUPOMNI',
            'name' => $account->name,
            'email' => $email,
            'messageText' => 'Your registration was successful. Your agent account is pending KYC approval. We will review your documents before you can use agent services.',
            'actionText' => 'Agent sign in',
            'actionUrl' => $account->loginUrl(),
        ]);
    }
}
