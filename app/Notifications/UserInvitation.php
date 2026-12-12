<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Invitation to a client (or to the platform): the link sets the password. */
class UserInvitation extends Notification
{
    public function __construct(
        public readonly string $token,
        public readonly string $organization,
        public readonly ?string $invitedBy,
        public readonly int $expiresInDays,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(User $notifiable): string
    {
        return route('invitation.show', ['token' => $this->token, 'email' => $notifiable->email]);
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Convite para o Equilibra.gov · {$this->organization}")
            ->greeting("Olá, {$notifiable->name}!")
            ->line(($this->invitedBy ? "{$this->invitedBy} convidou você" : 'Você foi convidado(a)')." para acessar o Equilibra.gov ({$this->organization}) com o perfil {$notifiable->role->label()}.")
            ->line($notifiable->role->description())
            ->action('Definir minha senha', $this->url($notifiable))
            ->line("O link vale por {$this->expiresInDays} dias. Se ele vencer, peça ao gestor que reenvie o convite.")
            ->salutation('Equilibra.gov');
    }
}
