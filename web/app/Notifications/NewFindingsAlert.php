<?php

namespace App\Notifications;

use App\Models\Finding;
use App\Services\Findings\Playbooks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Alert emails never contain the sensitive data itself: only the type, severity, first step and a link. */
class NewFindingsAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $count, public Finding $first) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $step = app(Playbooks::class)->nextStep($this->first);

        return (new MailMessage)
            ->subject(trans_choice('Nouvelle exposition importante détectée|:count nouvelles expositions importantes détectées', $this->count))
            ->greeting(__('Bonjour,'))
            ->line($this->count > 1
                ? __('La surveillance a trouvé :count nouveaux problèmes de gravité élevée ou critique.', ['count' => $this->count])
                : __('La surveillance a trouvé un nouveau problème de gravité :severity.', ['severity' => mb_strtolower($this->first->severity->label())]))
            ->line(__('Type : :type', ['type' => $this->typeLabel()]))
            ->when($step, fn (MailMessage $m) => $m->line(__('Première chose à faire : :step.', ['step' => $step['title']])))
            ->action(__('Voir le détail'), route('findings.show', $this->first))
            ->line(__('Pour votre sécurité, cet email ne contient aucune donnée exposée. Le détail est visible uniquement dans votre espace.'));
    }

    private function typeLabel(): string
    {
        return match ($this->first->type) {
            'breach_password' => __('mot de passe exposé dans une fuite de données'),
            'breach_no_password' => __('adresse email exposée dans une fuite de données'),
            'paste' => __('adresse publiée sur un site de partage'),
            default => __('exposition de données'),
        };
    }
}
