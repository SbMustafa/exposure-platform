<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SupportAccessRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $grantId, public string $reason) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Le support demande l’accès à votre compte'))
            ->greeting(__('Bonjour,'))
            ->line(__('Un membre du support demande à consulter vos éléments surveillés et vos résultats, pour la raison suivante :'))
            ->line('« '.$this->reason.' »')
            ->line(__('L’accès n’est accordé que si vous l’acceptez. Il dure 24 heures et chaque consultation est enregistrée.'))
            ->action(__('Répondre à la demande'), route('support-access.index'));
    }
}
