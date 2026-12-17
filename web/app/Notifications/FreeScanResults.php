<?php

namespace App\Notifications;

use App\Services\Findings\DataTypes;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\URL;

/** Results of a landing-page scan, sent only to the inbox that was scanned. */
class FreeScanResults extends Notification
{
    /**
     * @param  list<array{title: string, severity: string}>  $topFindings
     * @param  list<string>  $dataTypes
     * @param  list<string>  $actions
     */
    public function __construct(
        public string $freeScanId,
        public string $email,
        public int $breachCount,
        public array $topFindings,
        public array $dataTypes,
        public int $score,
        public string $grade,
        public array $actions,
        public bool $simulated,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // The email travels encrypted inside a signed link: it cannot be read or changed in transit logs.
        $claimUrl = URL::temporarySignedRoute('free-scan.claim', now()->addDays(7), [
            'freeScan' => $this->freeScanId,
            'e' => Crypt::encryptString($this->email),
        ]);

        return (new MailMessage)
            ->subject(__('Résultat de votre analyse : note :grade', ['grade' => $this->grade]))
            ->markdown('mail.free-scan-results', [
                'breachCount' => $this->breachCount,
                'topFindings' => $this->topFindings,
                'dataTypes' => DataTypes::labels($this->dataTypes),
                'score' => $this->score,
                'grade' => $this->grade,
                'actions' => $this->actions,
                'simulated' => $this->simulated,
                'claimUrl' => $claimUrl,
            ]);
    }
}
