<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrganizationInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $organization, public string $inviter, public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':inviter vous invite à rejoindre :org', ['inviter' => $this->inviter, 'org' => $this->organization]))
            ->greeting(__('Bonjour,'))
            ->line(__(':inviter vous invite à rejoindre l’espace de sécurité de :org.', ['inviter' => $this->inviter, 'org' => $this->organization]))
            ->action(__('Rejoindre :org', ['org' => $this->organization]), route('invitations.accept', $this->token))
            ->line(__('Le lien est valable 7 jours. Connectez-vous ou créez un compte avec cette adresse email.'));
    }
}
