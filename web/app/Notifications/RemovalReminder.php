<?php

namespace App\Notifications;

use App\Models\RemovalRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the user a removal request needs their attention (a follow-up is due, or the legal deadline
 * passed and a CNIL complaint can be filed). Contains only the target's name and a link — no exposed
 * data.
 */
class RemovalReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public RemovalRequest $request, public bool $deadlineMissed) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->greeting(__('Bonjour,'));

        if ($this->deadlineMissed) {
            return $message
                ->subject(__('Délai légal dépassé : vous pouvez saisir la CNIL'))
                ->line(__('Votre demande auprès de :target est restée sans réponse passé le délai légal.', ['target' => $this->request->target_name]))
                ->line(__('Vous pouvez désormais déposer une plainte auprès de la CNIL — nous la pré-remplissons pour vous.'))
                ->action(__('Voir la demande'), route('removal.show', $this->request));
        }

        return $message
            ->subject(__('Relance d’une demande de suppression'))
            ->line(__('Il est temps de relancer votre demande auprès de :target.', ['target' => $this->request->target_name]))
            ->action(__('Voir la demande'), route('removal.show', $this->request));
    }
}
