<?php

namespace Tests\Feature;

use App\Services\VersionService;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class VersionServiceTest extends TestCase
{
    public function test_installed_version_is_read_from_the_scalar_version_yaml_file(): void
    {
        $this->assertSame(
            trim((string) file_get_contents(base_path('version.yml'))),
            app(VersionService::class)->installed(),
        );
    }

    public function test_stable_and_beta_endpoints_request_the_current_updater_revision(): void
    {
        $service = app(VersionService::class);

        foreach (['stable', 'beta'] as $channel) {
            parse_str((string) parse_url($service->endpoint($channel), PHP_URL_QUERY), $query);

            $this->assertSame(VersionService::UPDATER_REVISION, $query['updater-rev'] ?? null);
        }
    }

    public function test_latest_version_is_read_as_a_plain_text_semver_string(): void
    {
        Http::fake([
            '*' => Http::response("v4.9.0-beta.1\n", 200),
        ]);

        $this->assertSame('4.9.0-beta.1', app(VersionService::class)->latest('beta'));

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'updater-rev=2.0');
        });
    }

    public function test_invalid_remote_version_is_rejected(): void
    {
        Http::fake([
            '*' => Http::response('{"version":"4.9.0"}', 200),
        ]);

        $this->expectException(RuntimeException::class);

        app(VersionService::class)->latest('stable');
    }
}
