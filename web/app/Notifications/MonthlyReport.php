<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Monthly executive summary, sent as a PDF to the organization's owner and admins. */
class MonthlyReport extends Notification
{
    public function __construct(public string $organization, public string $pdf, public string $filename) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Synthèse sécurité du mois : :org', ['org' => $this->organization]))
            ->greeting(__('Bonjour,'))
            ->line(__('Vous trouverez ci-joint la synthèse mensuelle de l’exposition de :org.', ['org' => $this->organization]))
            ->action(__('Ouvrir mon tableau de bord'), route('dashboard'))
            ->attachData($this->pdf, $this->filename, ['mime' => 'application/pdf']);
    }
}
