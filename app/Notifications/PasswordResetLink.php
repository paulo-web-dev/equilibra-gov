<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Esqueci a senha", in Portuguese, pointing to the web interface. */
class PasswordResetLink extends Notification
{
    public function __construct(public readonly string $token) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(User $notifiable): string
    {
        return route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]);
    }

    public function toMail(User $notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject('Redefinição de senha · Equilibra.gov')
            ->greeting("Olá, {$notifiable->name}!")
            ->line('Recebemos um pedido para redefinir a senha da sua conta no Equilibra.gov.')
            ->action('Redefinir minha senha', $this->url($notifiable))
            ->line("O link vale por {$minutes} minutos. Se você não pediu a redefinição, ignore este e-mail: sua senha continua a mesma.")
            ->salutation('Equilibra.gov');
    }
}
