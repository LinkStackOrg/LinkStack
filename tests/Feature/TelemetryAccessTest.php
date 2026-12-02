<?php

namespace Tests\Feature;

use App\Services\TrustedUpdaterIpAllowlist;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelemetryAccessTest extends TestCase
{
    public function test_license_endpoint_serves_the_bundled_license_with_fixed_attribution(): void
    {
        $this->get('/license')
            ->assertOk()
            ->assertSee('Copyright (C) Julian Prieber', false)
            ->assertSee('GNU AFFERO GENERAL PUBLIC LICENSE', false);
    }

    public function test_local_privacy_disclosure_is_available_without_opt_in(): void
    {
        $this->get('/privacy.yml')
            ->assertOk()
            ->assertSee('callback_secret', false)
            ->assertSee('trusted-hosts:', false);
    }

    public function test_telemetry_endpoint_returns_gone_when_consent_is_disabled(): void
    {
        config([
            'updater.trusted_ips_url' => 'https://linkstack.org/trusted-ips.txt',
            'updater.trusted_ips_fallback_url' => '',
            'updater.telemetry_enabled' => false,
        ]);
        Http::fake([
            '*' => Http::response("192.0.2.10\n", 200),
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
            ->getJson('/telemetry/v1?challenge=0123456789abcdefghijklmnopqrstuv')
            ->assertStatus(410);
    }

    public function test_telemetry_rate_limit_runs_before_the_external_ip_lookup(): void
    {
        config([
            'updater.trusted_ips_url' => 'https://trusted.example/hosts.htm',
            'updater.trusted_ips_fallback_url' => '',
            'updater.telemetry_enabled' => false,
        ]);
        $lookupCount = 0;
        Http::fake(function () use (&$lookupCount) {
            $lookupCount++;

            return Http::response("203.0.113.51\n", 200);
        });

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.51'])
            ->getJson('/telemetry/v1?challenge=' . str_repeat('r', 32))
            ->assertStatus(410);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.51'])
            ->getJson('/telemetry/v1?challenge=' . str_repeat('r', 32))
            ->assertStatus(429);

        $this->assertSame(1, $lookupCount);
    }

    public function test_telemetry_challenge_is_only_accepted_for_its_registered_domain(): void
    {
        config([
            'updater.trusted_ips_url' => 'https://trusted.example/hosts.htm',
            'updater.trusted_ips_fallback_url' => '',
            'updater.telemetry_enabled' => true,
            'updater.telemetry_revision' => \App\Services\LinkStackTelemetry::DISCLOSURE_REVISION,
        ]);
        $allowlist = \Mockery::mock(TrustedUpdaterIpAllowlist::class);
        $allowlist->shouldReceive('allows')->once()->andReturn(true);
        $this->app->instance(TrustedUpdaterIpAllowlist::class, $allowlist);
        $challenge = str_repeat('c', 32);
        app(\App\Services\UpdaterCache::class)->store()->put(
            app(\App\Services\TelemetryRegistrationService::class)->challengeKey($challenge),
            'registered.example',
            600,
        );

        $this->withHeader('Host', 'different.example')
            ->withServerVariables([
                'REMOTE_ADDR' => '192.0.2.21',
            ])
            ->getJson('/telemetry/v1?challenge=' . $challenge)
            ->assertNotFound();
    }

    public function test_remote_update_trigger_rejects_an_ip_not_in_the_fresh_allowlist(): void
    {
        config([
            'updater.trusted_ips_url' => 'https://linkstack.org/trusted-ips.txt',
            'updater.trusted_ips_fallback_url' => '',
        ]);
        Http::fake([
            '*' => Http::response("192.0.2.10\n", 200),
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
            ->postJson('/update/auto-trigger')
            ->assertNotFound();
    }

    public function test_remote_update_trigger_requires_both_opt_ins_after_ip_validation(): void
    {
        config([
            'updater.trusted_ips_url' => 'https://linkstack.org/trusted-ips.txt',
            'updater.trusted_ips_fallback_url' => '',
            'updater.automatic' => true,
            'updater.telemetry_enabled' => false,
            'updater.telemetry_revision' => '',
            'updater.callback_secret' => 'a-very-long-test-callback-secret-value',
        ]);
        Http::fake([
            '*' => Http::response("192.0.2.100\n", 200),
        ]);

        $timestamp = (string) time();
        $nonce = str_repeat('n', 24);
        $signature = hash_hmac('sha256', $timestamp . "\n" . $nonce . "\n[]", 'a-very-long-test-callback-secret-value');

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.100'])
            ->postJson('/update/auto-trigger', [], [
                'X-LinkStack-Timestamp' => $timestamp,
                'X-LinkStack-Nonce' => $nonce,
                'X-LinkStack-Signature' => $signature,
            ])
            ->assertNotFound();
    }
}
