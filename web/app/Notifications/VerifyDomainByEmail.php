<?php

namespace App\Notifications;

use App\Models\Asset;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/** Sent to admin@, postmaster@ or webmaster@ of a domain, to prove the account controls it. */
class VerifyDomainByEmail extends Notification implements ShouldQueue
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
            ->subject(__('Confirmez la surveillance du domaine :domain', ['domain' => $this->asset->display_value]))
            ->greeting(__('Bonjour,'))
            ->line(__('Quelqu’un demande à surveiller la sécurité du domaine :domain (fuites, configuration email, services exposés).', ['domain' => $this->asset->display_value]))
            ->line(__('Si cette demande vient de votre organisation, confirmez ci-dessous (lien valable 24 heures, à ouvrir depuis le compte qui a fait la demande).'))
            ->action(__('Confirmer la propriété du domaine'), $url)
            ->line(__('Sinon, ignorez cet email : aucune analyse ne sera faite sans confirmation.'));
    }
}
