<?php

namespace Tests\Unit;

use App\Services\LinkStackTelemetry;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class LinkStackTelemetryTest extends TestCase
{
    public function test_v1_payload_contains_only_the_disclosed_fields(): void
    {
        $query = Mockery::mock();
        $query->shouldReceive('count')->once()->andReturn(7);
        DB::shouldReceive('table')->once()->with('users')->andReturn($query);
        config([
            'updater.automatic' => true,
            'updater.beta_channel' => false,
            'updater.registration_enabled' => true,
        ]);

        $payload = app(LinkStackTelemetry::class)->payload('example.org', str_repeat('c', 32));

        $this->assertSame([
            'disclosure_revision',
            'domain',
            'linkstack_version',
            'php_version',
            'php_extensions',
            'user_count',
            'configuration',
            'challenge',
        ], array_keys($payload));
        $this->assertSame('example.org', $payload['domain']);
        $this->assertSame(7, $payload['user_count']);
        $this->assertSame([
            'auto_updates' => true,
            'beta_channel' => false,
            'registration_enabled' => true,
        ], $payload['configuration']);
        $this->assertArrayNotHasKey('email', $payload);
        $this->assertArrayNotHasKey('phpinfo', $payload);
    }
}
