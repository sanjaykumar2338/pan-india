<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $token) {}

    public function via(object $notifiable): array { return ['mail']; }

    public function toMail(object $notifiable): MailMessage
    {
        $account = $notifiable->notificationAccount();
        $email = $account->notificationEmail();

        return (new MailMessage)->subject('Reset your ZUPOMNI password')->view('emails.account', [
            'heading' => 'Reset your password',
            'name' => $account->name,
            'email' => $email,
            'messageText' => 'Use the button below to set a new password. This link is valid for 10 minutes. It can only be used once. If you did not request this, you can ignore this email.',
            'actionText' => 'Reset password',
            'actionUrl' => route('password.reset', ['token' => $this->token, 'email' => $email]),
        ]);
    }
}
