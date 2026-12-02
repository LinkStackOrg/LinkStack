<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class LinkStackTelemetry
{
    public const DISCLOSURE_REVISION = 'v1';

    public function payload(string $domain, ?string $challenge = null): array
    {
        $payload = [
            'disclosure_revision' => self::DISCLOSURE_REVISION,
            'domain' => strtolower($domain),
            'linkstack_version' => app(VersionService::class)->installed(),
            'php_version' => PHP_VERSION,
            'php_extensions' => get_loaded_extensions(),
            'user_count' => DB::table('users')->count(),
            'configuration' => [
                'auto_updates' => filter_var(config('updater.automatic'), FILTER_VALIDATE_BOOLEAN),
                'beta_channel' => filter_var(config('updater.beta_channel'), FILTER_VALIDATE_BOOLEAN),
                'registration_enabled' => filter_var(config('updater.registration_enabled'), FILTER_VALIDATE_BOOLEAN),
            ],
        ];

        sort($payload['php_extensions']);

        if ($challenge !== null) {
            $payload['challenge'] = $challenge;
        }

        return $payload;
    }
}
