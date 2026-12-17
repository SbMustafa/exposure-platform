<?php

namespace App\Notifications;

use App\Enums\Severity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Daily or weekly digest of new medium/low findings. Counts only, never the exposed data. */
class FindingsDigest extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<string, int> $counts severity value => count */
    public function __construct(public array $counts, public string $frequency, public ?string $organization = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $total = array_sum($this->counts);
        $period = $this->frequency === 'weekly' ? __('hebdomadaire') : __('quotidien');
        $mail = (new MailMessage)
            ->subject(($this->organization ? "[{$this->organization}] " : '').trans_choice('Votre résumé :period : :count nouveau point|Votre résumé :period : :count nouveaux points', $total, ['period' => $period]))
            ->greeting(__('Bonjour,'))
            ->line(trans_choice('Depuis votre dernier résumé, la surveillance a relevé :count nouveau point à examiner :|Depuis votre dernier résumé, la surveillance a relevé :count nouveaux points à examiner :', $total));

        foreach ($this->counts as $severity => $count) {
            $label = Severity::tryFrom($severity)?->label() ?? $severity;
            $mail->line(__('- Gravité :severity : :count', ['severity' => mb_strtolower($label), 'count' => $count]));
        }

        return $mail->action(__('Voir mon plan d’action'), route('findings.next'))
            ->line(__('Vous pouvez changer la fréquence de ce résumé dans vos préférences.'));
    }
}
