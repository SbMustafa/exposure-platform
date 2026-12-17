<?php

namespace Tests\Unit;

use App\Enums\Severity;
use App\Services\Breach\BreachRecord;
use App\Services\Breach\FakeBreachSource;
use App\Services\Findings\BreachModule;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BreachSeverityTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'recent password leak is critical' => [['Email addresses', 'Passwords'], '-3 months', true, Severity::Critical],
            'old password leak is high' => [['Email addresses', 'Passwords'], '-3 years', true, Severity::High],
            'phone and address is medium' => [['Email addresses', 'Names', 'Phone numbers'], '-2 years', true, Severity::Medium],
            'email only is low' => [['Email addresses'], '-6 years', true, Severity::Low],
            'unverified password leak drops one level' => [['Email addresses', 'Passwords'], '-3 years', false, Severity::Medium],
            'ID numbers raise one level' => [['Email addresses', 'Phone numbers', 'Government issued IDs'], '-2 years', true, Severity::High],
        ];
    }

    #[DataProvider('cases')]
    public function test_severity_rules(array $classes, string $age, bool $verified, Severity $expected): void
    {
        $breach = new BreachRecord('X', 'X', null, CarbonImmutable::now()->modify($age), null, 10, $classes, $verified, false, false, '');

        $this->assertSame($expected, (new BreachModule(new FakeBreachSource))->severityFor($breach));
    }

    public function test_provider_html_is_stripped_from_descriptions(): void
    {
        $record = BreachRecord::fromHibp(['Name' => 'X', 'Description' => 'Hello <script>alert(1)</script><a href="x">link</a> &amp; co']);

        $this->assertSame('Hello alert(1)link & co', $record->description);
    }
}
