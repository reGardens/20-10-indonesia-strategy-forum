<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class IsfResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $resetUrl = url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        $expiresInMinutes = (int) config('auth.passwords.'.config('auth.defaults.passwords', 'users').'.expire', 60);
        $userName = trim((string) ($notifiable->name ?: (($notifiable->first_name ?? '').' '.($notifiable->last_name ?? '')))) ?: 'Anggota ISF';

        return (new MailMessage)
            ->subject('Reset Kata Sandi Akun Anda — Indonesia Strategy Forum (ISF)')
            ->view('emails.isf.password_reset', [
                'user' => $notifiable,
                'userName' => $userName,
                'resetUrl' => $resetUrl,
                'expiresInMinutes' => $expiresInMinutes,
            ]);
    }
}
