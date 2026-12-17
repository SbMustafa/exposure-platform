<?php

namespace App\Notifications;

use App\Models\Asset;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DomainVerificationLost extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Asset $asset) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('La preuve de propriété de :domain a disparu', ['domain' => $this->asset->display_value]))
            ->greeting(__('Bonjour,'))
            ->line(__('Nous ne trouvons plus la preuve de propriété de :domain (enregistrement DNS ou fichier de vérification).', ['domain' => $this->asset->display_value]))
            ->line(__('Par sécurité, les analyses de ce domaine sont suspendues jusqu’à ce que la preuve soit remise en place.'))
            ->action(__('Vérifier à nouveau le domaine'), route('assets.show', $this->asset));
    }
}
