<?php

namespace App\Notifications;

use App\Models\Finding;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Nudges the assignee when a finding reaches, or has passed, its due date. No exposed data. */
class FindingDueReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Finding $finding, public bool $overdue) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->overdue
                ? __('Échéance dépassée pour un problème de sécurité')
                : __('Échéance aujourd’hui pour un problème de sécurité'))
            ->greeting(__('Bonjour,'))
            ->line($this->overdue
                ? __('Un problème de sécurité qui vous est attribué a dépassé son échéance du :date.', ['date' => $this->finding->due_on->isoFormat('LL')])
                : __('Un problème de sécurité qui vous est attribué arrive à échéance aujourd’hui.'))
            ->line(__('Gravité : :severity', ['severity' => $this->finding->severity->label()]))
            ->action(__('Voir le détail'), route('findings.show', $this->finding))
            ->line(__('Pour votre sécurité, cet email ne contient aucune donnée exposée. Le détail est visible uniquement dans votre espace.'));
    }
}
