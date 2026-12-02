<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class VersionService
{
    public const UPDATER_REVISION = '2.0';

    public function installed(): string
    {
        $path = base_path('version.yml');
        if (!is_file($path)) {
            throw new RuntimeException('The installed version file is missing.');
        }

        return $this->validate((string) file_get_contents($path), 'installed');
    }

    public function endpoint(string $channel): string
    {
        $url = match ($channel) {
            'stable' => env('VERSION_SERVER', 'https://version.linkstack.org/'),
            'beta' => env('BETA_SERVER', 'https://beta.linkstack.org/'),
            default => throw new RuntimeException('Unknown version channel: ' . $channel),
        };
        $separator = str_contains($url, '?') ? '&' : '?';

        return $url . $separator . 'updater-rev=' . self::UPDATER_REVISION;
    }

    public function latest(string $channel): string
    {
        $response = Http::timeout(5)->get($this->endpoint($channel));
        $response->throw();

        return $this->validate($response->body(), $channel . ' server');
    }

    private function validate(string $version, string $source): string
    {
        $version = trim($version);
        if (!preg_match('/^v?(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?$/', $version)) {
            throw new RuntimeException('The ' . $source . ' version is not a valid plain-text version string.');
        }

        return ltrim($version, 'v');
    }
}
