<?php

namespace App\Services;

use App\Enums\Severity;
use App\Models\Finding;
use App\Models\Organization;
use App\Services\Domain\SafeHttp;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pushes security alerts to an organization's Slack or Teams channel via an incoming webhook.
 * Like alert emails, a webhook message NEVER carries the exposed data itself: only the count,
 * severity, a generic type label and a link back to the app. The URL is customer-provided, so every
 * request goes through SafeHttp's SSRF guard. Delivery failures are logged, never thrown — a broken
 * webhook must not break a scan.
 */
final class WebhookNotifier
{
    public function __construct(private readonly SafeHttp $http) {}

    /** Real alert: N new urgent findings, worst one first. Returns true if delivered. */
    public function urgent(Organization $org, int $count, Finding $first): bool
    {
        if (! $org->hasWebhook()) {
            return false;
        }

        $title = trans_choice(
            'Nouvelle exposition importante|:count nouvelles expositions importantes',
            $count,
            ['count' => $count]
        );
        $lines = [
            __('Gravité : :severity', ['severity' => $first->severity->label()]),
            __('Type : :type', ['type' => $this->typeLabel($first)]),
            __('Organisation : :name', ['name' => $org->name]),
        ];

        return $this->deliver($org, $title, $lines, route('findings.index'), (string) $first->severity->value);
    }

    /**
     * The periodic (daily/weekly) roundup of medium/low findings to the channel. Like every webhook
     * message, it carries only counts by severity — never the exposed data. Returns true if delivered.
     *
     * @param  array<string, int>  $counts  severity value => number of findings
     */
    public function digest(Organization $org, array $counts, string $frequency): bool
    {
        if (! $org->hasWebhook() || $counts === []) {
            return false;
        }

        $total = array_sum($counts);
        $title = $frequency === 'weekly'
            ? trans_choice('Résumé hebdomadaire : une exposition à traiter|Résumé hebdomadaire : :count expositions à traiter', $total, ['count' => $total])
            : trans_choice('Résumé quotidien : une exposition à traiter|Résumé quotidien : :count expositions à traiter', $total, ['count' => $total]);

        $lines = [__('Organisation : :name', ['name' => $org->name])];
        foreach ($counts as $severity => $count) {
            $lines[] = Severity::from($severity)->label().' : '.$count;
        }

        return $this->deliver($org, $title, $lines, route('findings.index'), 'info');
    }

    /** A test message, sent when an admin saves or tests the webhook. */
    public function test(Organization $org): bool
    {
        return $this->deliver(
            $org,
            __('Test de la surveillance d’exposition'),
            [__('Si vous voyez ce message, les alertes de sécurité arriveront bien dans ce canal.')],
            route('dashboard'),
            'info'
        );
    }

    private function deliver(Organization $org, string $title, array $lines, string $url, string $severity): bool
    {
        $payload = $org->alert_webhook_type === 'teams'
            ? $this->teamsPayload($title, $lines, $url, $severity)
            : $this->slackPayload($title, $lines, $url);

        try {
            $ok = $this->http->postJson($org->alert_webhook_url, $payload);
        } catch (Throwable $e) {
            $ok = false;
            Log::warning('Webhook alert failed', ['org' => $org->id, 'reason' => $e->getMessage()]);
        }

        $this->recordOutcome($org, $ok);

        return $ok;
    }

    private function recordOutcome(Organization $org, bool $ok): void
    {
        if ($ok && $org->alert_webhook_failing_since !== null) {
            $org->forceFill(['alert_webhook_failing_since' => null])->saveQuietly();
        } elseif (! $ok && $org->alert_webhook_failing_since === null) {
            $org->forceFill(['alert_webhook_failing_since' => now()])->saveQuietly();
        }
    }

    private function slackPayload(string $title, array $lines, string $url): array
    {
        $text = '*'.$title.'*'."\n".implode("\n", $lines)."\n".__('Voir le détail').' : '.$url;

        return ['text' => $text];
    }

    private function teamsPayload(string $title, array $lines, string $url, string $severity): array
    {
        return [
            '@type' => 'MessageCard',
            '@context' => 'https://schema.org/extensions',
            'themeColor' => match ($severity) {
                'critical' => 'C0392B',
                'high' => 'E67E22',
                default => '2D6CDF',
            },
            'summary' => $title,
            'title' => $title,
            'text' => implode("  \n", $lines),
            'potentialAction' => [[
                '@type' => 'OpenUri',
                'name' => __('Voir le détail'),
                'targets' => [['os' => 'default', 'uri' => $url]],
            ]],
        ];
    }

    private function typeLabel(Finding $f): string
    {
        return match ($f->type) {
            'breach_password' => __('mot de passe exposé dans une fuite de données'),
            'breach_no_password' => __('adresse email exposée dans une fuite de données'),
            'paste' => __('adresse publiée sur un site de partage'),
            default => __('exposition de données'),
        };
    }
}
