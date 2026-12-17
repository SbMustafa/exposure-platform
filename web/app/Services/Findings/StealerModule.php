<?php

namespace App\Services\Findings;

use App\Enums\Severity;
use App\Services\Stealer\StealerRecord;
use App\Services\Stealer\StealerSource;

/**
 * Stealer logs: a match means a device used by this person was infected by malware that copied the
 * passwords saved in its browser, not that a website was hacked. Critical when under 90 days old,
 * since stolen session cookies may still work.
 */
final class StealerModule
{
    public const MODULE = 'stealer';

    public function __construct(private readonly StealerSource $source) {}

    /** @return list<FindingDraft> */
    public function scan(string $email, bool $employee = false): array
    {
        return array_map(fn (StealerRecord $r) => $this->draft($r, $employee), $this->source->forEmail($email));
    }

    public function severityFor(StealerRecord $r): Severity
    {
        return $r->compromisedAt && $r->compromisedAt->gt(now()->subDays(90)) ? Severity::Critical : Severity::High;
    }

    private function draft(StealerRecord $r, bool $employee): FindingDraft
    {
        $params = [
            'date' => $r->compromisedAt?->toDateString() ?? '',
            'family' => $r->malwareFamily ?? '?',
            'count' => $r->corporateServices + $r->userServices,
            'corporate' => $r->corporateServices,
        ];
        $title = 'Un appareil infecté par un logiciel espion a volé vos identifiants';
        $summary = 'Un ordinateur sur lequel vous vous êtes connecté a été infecté par le logiciel espion :family. Il a copié les identifiants enregistrés dans le navigateur : :count sites, dont :corporate professionnels. Ce n’est pas un site qui a été piraté : c’est l’appareil.';

        return new FindingDraft(
            module: self::MODULE,
            type: 'stealer_log',
            fingerprint: hash('sha256', 'stealer|'.$r->key()),
            title: __($title),
            summary: __($summary, $params),
            severity: $this->severityFor($r),
            evidence: array_filter([
                'compromised_on' => $r->compromisedAt?->toDateString(),
                'malware' => $r->malwareFamily,
                // The device model is the owner's own information; a company never sees it for employees.
                'operating_system' => $employee ? null : $r->operatingSystem,
                'corporate_services' => $r->corporateServices,
                'user_services' => $r->userServices,
                'websites' => $employee ? [] : $r->websites,
                '_title' => ['k' => $title, 'p' => []],
                '_summary' => ['k' => $summary, 'p' => $params],
            ], fn ($v) => $v !== null && $v !== []),
            dataTypes: ['Passwords', 'Auth tokens'],
            source: $this->source->name(),
            isSimulated: $this->source->isSimulated(),
            occurredOn: $r->compromisedAt,
        );
    }
}
