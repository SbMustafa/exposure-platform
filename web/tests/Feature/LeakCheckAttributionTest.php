<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeakCheckAttributionTest extends TestCase
{
    use RefreshDatabase;

    public function test_attribution_link_shown_on_every_layout_when_leakcheck_is_the_breach_source(): void
    {
        config(['providers.breach.driver' => 'leakcheck']);

        $this->get('/')->assertOk()->assertSee('Powered by LeakCheck')->assertSee('https://leakcheck.io', false);
        $this->get(route('login'))->assertOk()->assertSee('Powered by LeakCheck');
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertSee('Powered by LeakCheck');
    }

    public function test_attribution_link_hidden_with_another_breach_source(): void
    {
        config(['providers.breach.driver' => 'fake']);

        $this->get('/')->assertOk()->assertDontSee('Powered by LeakCheck');
    }
}
