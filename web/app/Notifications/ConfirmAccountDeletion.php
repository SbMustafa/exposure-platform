<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class ConfirmAccountDeletion extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute('account.delete.confirm', now()->addHour(), ['user' => $notifiable->getKey()]);

        return (new MailMessage)
            ->subject(__('Confirmez la suppression de votre compte'))
            ->greeting(__('Bonjour,'))
            ->line(__('Vous avez demandé la suppression de votre compte. Ce lien est valable une heure.'))
            ->action(__('Confirmer la suppression'), $url)
            ->line(__('Après confirmation, le compte est désactivé immédiatement et la surveillance s’arrête. Toutes vos données sont effacées définitivement sous 30 jours.'))
            ->line(__('Si vous n’êtes pas à l’origine de cette demande, ignorez cet email et changez votre mot de passe.'));
    }
}
