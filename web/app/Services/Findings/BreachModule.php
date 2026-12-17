<?php

namespace App\Services\Findings;

use App\Enums\Severity;
use App\Services\Breach\BreachRecord;
use App\Services\Breach\BreachSource;
use App\Services\Breach\PasteRecord;
use Carbon\CarbonImmutable;

/** Turns breach and paste results for one email into finding drafts. */
final class BreachModule
{
    public const MODULE = 'breach';

    public function __construct(private readonly BreachSource $source) {}

    /** @return list<FindingDraft> */
    public function scan(string $value, string $kind = 'email'): array
    {
        $drafts = array_map(fn ($b) => $this->fromBreach($b, $kind), $this->source->breachesFor($value));

        foreach ($this->source->pastesFor($value) as $paste) {
            $drafts[] = $this->fromPaste($paste);
        }

        // Some providers (LeakCheck free) give exposed data types only globally, not per breach.
        // In that case each breach is a plain "you are in breach X", plus one finding for the data types.
        $exposed = $this->source->exposedDataTypes($value);
        if ($exposed !== []) {
            $drafts[] = $this->fromExposedData($value, $exposed, $kind);
        }

        return $drafts;
    }

    public function severityFromTypes(array $types): Severity
    {
        $severity = match (true) {
            array_intersect($types, DataTypes::PASSWORDS) !== [] => Severity::High,
            array_intersect($types, DataTypes::PERSONAL) !== [] => Severity::Medium,
            default => Severity::Low,
        };

        return array_intersect($types, DataTypes::SENSITIVE) !== [] ? $severity->raise() : $severity;
    }

    /** @param list<string> $types */
    private function fromExposedData(string $email, array $types, string $kind = 'email'): FindingDraft
    {
        $hasPassword = array_intersect($types, DataTypes::PASSWORDS) !== [];
        $params = ['types' => mb_strtolower(implode(', ', DataTypes::labels($types)))];
        $title = 'Vos données personnelles sont exposées dans des fuites';
        $summary = 'À travers les fuites où apparaît votre adresse, ces données ont été exposées : :types. '
            .($hasPassword
                ? 'Comme un mot de passe figure parmi elles, changez-le partout où vous l’avez réutilisé et activez la double authentification.'
                : 'Ces informations servent à rendre les tentatives de phishing plus crédibles : restez vigilant.');

        return new FindingDraft(
            module: self::MODULE,
            type: 'exposed_data',
            fingerprint: hash('sha256', 'exposed_data'),
            title: __($title),
            summary: __($summary, $params),
            severity: $this->severityFromTypes($types),
            evidence: ['data_types' => $types, '_title' => ['k' => $title, 'p' => []], '_summary' => ['k' => $summary, 'p' => $params]],
            dataTypes: $types,
            source: $this->source->name(),
            isSimulated: $this->source->isSimulated(),
            occurredOn: null,
        );
    }

    public function severityFor(BreachRecord $b, ?CarbonImmutable $now = null): Severity
    {
        $now ??= CarbonImmutable::now();
        $classes = $b->dataClasses;
        $hasPassword = array_intersect($classes, DataTypes::PASSWORDS) !== [];
        $ageYears = $b->breachDate ? $b->breachDate->diffInYears($now) : 99;

        if ($b->isSpamList) {
            return Severity::Low;
        }

        $severity = match (true) {
            $hasPassword && $ageYears < 1 => Severity::Critical,
            $hasPassword => Severity::High,
            array_intersect($classes, DataTypes::PERSONAL) !== [] => Severity::Medium,
            // Only an email (or username): low, whatever its age.
            array_diff($classes, ['Email addresses', 'Usernames']) === [] => Severity::Low,
            $ageYears >= 5 => Severity::Low,
            default => Severity::Medium,
        };

        if (array_intersect($classes, DataTypes::SENSITIVE) !== [] || $b->isSensitive) {
            $severity = $severity->raise();
        }

        if (! $b->isVerified) {
            $severity = $severity->lower();
        }

        return $severity;
    }

    private function fromBreach(BreachRecord $b, string $kind = 'email'): FindingDraft
    {
        $hasPassword = array_intersect($b->dataClasses, DataTypes::PASSWORDS) !== [];

        return new FindingDraft(
            module: self::MODULE,
            type: $hasPassword ? 'breach_password' : 'breach_no_password',
            fingerprint: hash('sha256', 'breach|'.$b->name),
            title: FindingText::breachTitle($b->title, $kind),
            summary: FindingText::breachSummary($b->title, $b->breachDate, $b->pwnCount, $b->dataClasses, $b->isVerified, $kind),
            severity: $this->severityFor($b),
            evidence: [
                'breach' => $b->name,
                'title' => $b->title,
                'domain' => $b->domain,
                'accounts' => $b->pwnCount,
                'added_on' => $b->addedDate?->toDateString(),
                'verified' => $b->isVerified,
                'kind' => $kind,
                'description' => mb_substr($b->description, 0, 2000),
            ],
            dataTypes: $b->dataClasses,
            source: $this->source->name(),
            isSimulated: $this->source->isSimulated(),
            occurredOn: $b->breachDate,
        );
    }

    private function fromPaste(PasteRecord $p): FindingDraft
    {
        return new FindingDraft(
            module: self::MODULE,
            type: 'paste',
            fingerprint: hash('sha256', 'paste|'.$p->source.'|'.$p->id),
            title: FindingText::pasteTitle($p->source),
            summary: FindingText::pasteSummary($p->source, $p->date),
            severity: Severity::Medium,
            evidence: ['source' => $p->source, 'emails_in_paste' => $p->emailCount],
            dataTypes: ['Email addresses'],
            source: $this->source->name(),
            isSimulated: $this->source->isSimulated(),
            occurredOn: $p->date,
        );
    }
}
