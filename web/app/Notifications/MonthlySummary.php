<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MonthlySummary extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public ?int $score,
        public ?string $grade,
        public ?int $previousScore,
        public int $fixed,
        public int $new,
        public ?string $nextAction,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $trend = match (true) {
            $this->score === null || $this->previousScore === null => '',
            $this->score > $this->previousScore => ' '.__('(+:n ce mois-ci)', ['n' => $this->score - $this->previousScore]),
            $this->score < $this->previousScore => ' '.__('(:n ce mois-ci)', ['n' => $this->score - $this->previousScore]),
            default => ' '.__('(stable)'),
        };

        return (new MailMessage)
            ->subject(__('Votre bilan du mois'))
            ->greeting(__('Bonjour,'))
            ->line($this->score !== null ? __('Score d’exposition : :score/100, note :grade', ['score' => $this->score, 'grade' => $this->grade]).$trend.'.' : __('Votre score sera disponible après la première analyse.'))
            ->line(__('Problèmes corrigés ce mois-ci : :n', ['n' => $this->fixed]))
            ->line(__('Nouveaux problèmes détectés : :n', ['n' => $this->new]))
            ->when($this->nextAction, fn (MailMessage $m) => $m->line(__('Votre prochaine action : :action.', ['action' => $this->nextAction])))
            ->action(__('Ouvrir mon tableau de bord'), route('dashboard'));
    }
}
