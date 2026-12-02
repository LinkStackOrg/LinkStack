<?php

namespace Tests\Unit;

use App\Services\TrustedUpdaterIpAllowlist;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class TrustedUpdaterIpAllowlistTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['updater.trusted_ips_url' => 'https://raw.githubusercontent.com/LinkStackOrg/trusted-hosts/refs/heads/main/hosts.htm']);
    }

    public function test_it_accepts_addresses_inside_a_live_allowlist_cidr(): void
    {
        Http::fake([
            '*' => Http::response("192.0.2.0/24\n", 200),
        ]);

        $this->assertTrue(app(TrustedUpdaterIpAllowlist::class)->allows('192.0.2.42'));
        $this->assertFalse(app(TrustedUpdaterIpAllowlist::class)->allows('198.51.100.42'));
    }

    public function test_it_fetches_the_allowlist_again_for_each_authorization_check(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;

            return Http::response(
                ($calls === 1 ? '192.0.2.10' : '192.0.2.11') . "\n",
                200,
            );
        });

        $allowlist = app(TrustedUpdaterIpAllowlist::class);
        $this->assertTrue($allowlist->allows('192.0.2.10'));
        $this->assertFalse($allowlist->allows('192.0.2.10'));
        $this->assertSame(2, $calls);
    }

    public function test_it_fails_closed_for_an_invalid_document(): void
    {
        Http::fake([
            '*' => Http::response("not-an-ip-address\n", 200),
        ]);

        $this->expectException(RuntimeException::class);

        app(TrustedUpdaterIpAllowlist::class)->allows('192.0.2.10');
    }

    public function test_it_rejects_non_https_allowlist_sources(): void
    {
        config(['updater.trusted_ips_url' => 'http://linkstack.org/trusted-ips.txt']);

        $this->expectException(RuntimeException::class);

        app(TrustedUpdaterIpAllowlist::class)->allows('192.0.2.10');
    }

    public function test_it_uses_the_live_github_fallback_when_the_primary_http_source_fails(): void
    {
        config(['updater.trusted_ips_fallback_url' => 'https://linkstackorg.github.io/trusted-hosts/hosts.htm']);
        $calls = [];
        Http::fake(function ($request) use (&$calls) {
            $calls[] = $request->url();

            if (str_contains($request->url(), 'raw.githubusercontent.com')) {
                return Http::response('', 503);
            }

            return Http::response("192.0.2.10\n", 200);
        });

        $this->assertTrue(app(TrustedUpdaterIpAllowlist::class)->allows('192.0.2.10'));
        $this->assertCount(2, $calls);
    }

    public function test_it_does_not_fall_back_when_the_primary_document_is_malformed(): void
    {
        config(['updater.trusted_ips_fallback_url' => 'https://linkstackorg.github.io/trusted-hosts/hosts.htm']);
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;

            return Http::response("not-an-ip-address\n", 200);
        });

        try {
            app(TrustedUpdaterIpAllowlist::class)->allows('192.0.2.10');
            $this->fail('A malformed primary trusted-IP document must be rejected.');
        } catch (RuntimeException) {
            $this->assertSame(1, $calls);
        }
    }

    public function test_it_rejects_broad_trusted_networks(): void
    {
        Http::fake([
            '*' => Http::response("192.0.0.0/16\n", 200),
        ]);

        $this->expectException(RuntimeException::class);

        app(TrustedUpdaterIpAllowlist::class)->allows('192.0.2.10');
    }
}
