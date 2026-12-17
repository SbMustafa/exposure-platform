<?php

namespace App\Notifications;

use App\Models\Asset;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/** Sent to an email address added as an asset, to prove the account owns it. */
class VerifyAssetEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Asset $asset) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute('assets.verify', now()->addHours(24), [
            'asset' => $this->asset->id,
            'h' => substr($this->asset->value_hash, 0, 16),
        ]);

        return (new MailMessage)
            ->subject(__('Confirmez la surveillance de cette adresse'))
            ->greeting(__('Bonjour,'))
            ->line(__('Quelqu’un a demandé à surveiller cette adresse email contre les fuites de données.'))
            ->line(__('Si c’est vous, confirmez en cliquant ci-dessous (lien valable 24 heures). Vous devrez être connecté au compte qui a fait la demande.'))
            ->action(__('Confirmer cette adresse'), $url)
            ->line(__('Si vous n’êtes pas à l’origine de cette demande, ignorez cet email : rien ne sera analysé sans votre confirmation.'));
    }
}
