<?php

namespace Tests;

use App\Support\ProofOfWork;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /** Passwords that the fake Pwned Passwords API reports as leaked. */
    protected array $leakedPasswords = [];

    /** Solves an anti-bot challenge the way the browser does. */
    protected function solvedPow(): string
    {
        $c = app(ProofOfWork::class)->issue();
        for ($n = 0; $n <= $c['max']; $n++) {
            if (hash('sha256', $c['salt'].$n) === $c['challenge']) {
                return base64_encode(json_encode([...$c, 'number' => $n]));
            }
        }

        throw new \RuntimeException('unsolved');
    }

    protected function setUp(): void
    {
        parent::setUp();

        // No real network calls in tests.
        Http::preventStrayRequests();
        Http::fake(['api.pwnedpasswords.com/range/*' => function (Request $request) {
            $prefix = substr($request->url(), -5);
            $lines = collect($this->leakedPasswords)
                ->map(fn (string $p) => strtoupper(sha1($p)))
                ->filter(fn (string $h) => str_starts_with($h, $prefix))
                ->map(fn (string $h) => substr($h, 5).':4242');

            return Http::response($lines->push('0000000000000000000000000000000000A:1')->implode("\n"));
        }]);
    }
}
