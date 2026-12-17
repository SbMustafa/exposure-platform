<?php

namespace App\Services\Findings;

use Carbon\CarbonInterface;

/**
 * Builds a finding's title and plain-language summary in the current locale.
 * Findings are rendered from their facts at display time, so each user reads them in their own language.
 */
final class FindingText
{
    /** @param list<string> $dataClasses */
    public static function breachTitle(string $breach): string
    {
        return __('Votre email apparaît dans la fuite :breach', ['breach' => $breach]);
    }

    /** @param list<string> $dataClasses */
    public static function breachSummary(string $breach, ?CarbonInterface $date, int $accounts, array $dataClasses, bool $verified): string
    {
        $hasPassword = array_intersect($dataClasses, DataTypes::PASSWORDS) !== [];
        $locale = app()->getLocale();

        // Presence-only: the provider gives no per-breach data types (they are shown in the aggregate finding).
        if ($dataClasses === []) {
            return __('Votre adresse apparaît dans la fuite de données de :breach:date.', [
                'breach' => $breach,
                'date' => $date ? ' ('.$date->locale($locale)->isoFormat('MMMM YYYY').')' : '',
            ]).' '.__('Les types de données exposées sont regroupés dans le résultat « Vos données personnelles sont exposées dans des fuites ».');
        }

        return implode(' ', array_filter([
            __('Le service :breach a subi une fuite de données en :date.', [
                'breach' => $breach,
                'date' => $date?->locale($locale)->isoFormat('MMMM YYYY') ?? __('une date inconnue'),
            ]),
            $accounts > 0 ? __('Votre adresse fait partie des :count comptes exposés.', ['count' => number_format($accounts, 0, ',', $locale === 'fr' ? ' ' : ',')]) : null,
            __('Données exposées : :types.', ['types' => mb_strtolower(implode(', ', DataTypes::labels($dataClasses)))]),
            $hasPassword
                ? __('Un attaquant peut essayer ce mot de passe sur vos autres comptes : s’il est réutilisé ailleurs, ces comptes sont en danger.')
                : __('Aucun mot de passe n’a fuité, mais ces informations servent à rendre les emails de phishing plus crédibles.'),
            $verified ? null : __('Cette fuite n’a pas été confirmée par le fournisseur.'),
        ]));
    }

    public static function pasteTitle(string $source): string
    {
        return __('Votre email a été publié sur un site de partage (:source)', ['source' => $source]);
    }

    public static function pasteSummary(string $source, ?CarbonInterface $date): string
    {
        $when = $date ? ' '.__('le :date', ['date' => $date->locale(app()->getLocale())->isoFormat('LL')]) : '';

        return __('Votre adresse figure dans un texte publié sur :source:when.', ['source' => $source, 'when' => $when])
            .' '.__('Ces publications contiennent souvent des listes d’identifiants issues de fuites.');
    }
}
