<?php

namespace App\Notifications;

use App\Models\Finding;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a team member a finding (or several) is now theirs to handle. Like every alert, it carries
 * no exposed data — only the type, severity, optional due date and a link.
 */
class FindingAssigned extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Finding $finding, public int $count = 1, public ?string $assignedBy = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->greeting(__('Bonjour,'));

        if ($this->count > 1) {
            $m->subject(__(':count problèmes de sécurité vous ont été attribués', ['count' => $this->count]))
                ->line(__('On vous a attribué :count problèmes de sécurité à traiter.', ['count' => $this->count]))
                ->action(__('Voir mes problèmes'), route('findings.index', ['responsable' => (string) $notifiable->id]));
        } else {
            $m->subject(__('Un problème de sécurité vous a été attribué'))
                ->line(__('On vous a attribué un problème de sécurité à traiter.'))
                ->line(__('Type : :type', ['type' => $this->typeLabel()]))
                ->line(__('Gravité : :severity', ['severity' => $this->finding->severity->label()]))
                ->when($this->finding->due_on, fn (MailMessage $mm) => $mm->line(__('Échéance : :date.', ['date' => $this->finding->due_on->isoFormat('LL')])))
                ->action(__('Voir le détail'), route('findings.show', $this->finding));
        }

        if ($this->assignedBy) {
            $m->line(__('Attribué par :who.', ['who' => $this->assignedBy]));
        }

        return $m->line(__('Pour votre sécurité, cet email ne contient aucune donnée exposée. Le détail est visible uniquement dans votre espace.'));
    }

    private function typeLabel(): string
    {
        return match ($this->finding->type) {
            'breach_password' => __('mot de passe exposé dans une fuite de données'),
            'breach_no_password' => __('adresse email exposée dans une fuite de données'),
            'paste' => __('adresse publiée sur un site de partage'),
            default => __('exposition de données'),
        };
    }
}
