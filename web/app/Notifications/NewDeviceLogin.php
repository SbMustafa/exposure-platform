<?php

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewDeviceLogin extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $device, public string $ip, public CarbonInterface $at) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $when = $this->at->copy()->setTimezone($notifiable->timezone ?: 'Europe/Paris')->locale($notifiable->locale ?: 'fr')->isoFormat('LLLL');

        return (new MailMessage)
            ->subject(__('Nouvelle connexion à votre compte'))
            ->greeting(__('Bonjour,'))
            ->line(__('Votre compte vient d’être utilisé depuis un appareil que nous ne connaissions pas.'))
            ->line(__('Appareil : :device', ['device' => $this->device]))
            ->line(__('Adresse IP : :ip', ['ip' => $this->ip]))
            ->line(__('Date : :date', ['date' => $when]))
            ->line(__('Si c’est vous, il n’y a rien à faire.'))
            ->action(__('Ce n’est pas moi : sécuriser mon compte'), route('settings.security'))
            ->line(__('Si ce n’est pas vous, changez votre mot de passe tout de suite : cela déconnecte automatiquement toutes les autres sessions.'));
    }
}
