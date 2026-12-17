<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentFailed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ?string $organization = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Le paiement de votre abonnement a échoué'))
            ->greeting(__('Bonjour,'))
            ->line($this->organization
                ? __('Le prélèvement de l’abonnement de :org n’a pas pu être effectué.', ['org' => $this->organization])
                : __('Le prélèvement de votre abonnement n’a pas pu être effectué.'))
            ->line(__('Nous réessaierons automatiquement pendant 14 jours. Sans paiement, la surveillance sera suspendue ; vos données restent conservées 90 jours.'))
            ->action(__('Mettre à jour le moyen de paiement'), route('billing.show'));
    }
}
