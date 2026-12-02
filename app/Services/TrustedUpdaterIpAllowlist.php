<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;

class TrustedUpdaterIpAllowlist
{
    public function allows(string $clientIp): bool
    {
        if (filter_var($clientIp, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        foreach ($this->fetchRanges() as $range) {
            if (IpUtils::checkIp($clientIp, $range)) {
                return true;
            }
        }

        return false;
    }

    private function fetchRanges(): array
    {
        $url = (string) config('updater.trusted_ips_url');
        try {
            return $this->fetchRangesFrom($url);
        } catch (ConnectionException | RequestException $exception) {
            report($exception);
        }

        $fallbackUrl = (string) config('updater.trusted_ips_fallback_url');
        if ($fallbackUrl === '') {
            throw new RuntimeException('The primary trusted updater IP-list source is unavailable and no fallback is configured.');
        }

        return $this->fetchRangesFrom($fallbackUrl);
    }

    private function fetchRangesFrom(string $url): array
    {
        $parts = parse_url($url);
        if (
            !is_array($parts)
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            throw new RuntimeException('The trusted updater IP-list URL must be an HTTPS URL without credentials.');
        }

        $response = Http::connectTimeout(2)
            ->timeout(4)
            ->withOptions(['allow_redirects' => false])
            ->accept('text/plain')
            ->get($url);

        $response->throw();
        if (!$response->successful()) {
            throw new RuntimeException('The trusted updater IP-list source returned an unsuccessful response.');
        }
        $body = $response->body();
        if (strlen($body) > 65536) {
            throw new RuntimeException('The trusted updater IP list exceeds the maximum size.');
        }

        $ranges = [];
        foreach (preg_split('/\r\n|\r|\n/', $body) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (!$this->isValidRange($line)) {
                throw new RuntimeException('The trusted updater IP list contains an invalid entry.');
            }
            $ranges[] = $line;
        }

        if ($ranges === []) {
            throw new RuntimeException('The trusted updater IP list is empty.');
        }

        return array_values(array_unique($ranges));
    }

    private function isValidRange(string $range): bool
    {
        [$address, $prefix] = array_pad(explode('/', $range, 2), 2, null);
        $flags = FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6;
        if (filter_var($address, FILTER_VALIDATE_IP, $flags) === false) {
            return false;
        }
        if ($prefix === null) {
            return true;
        }

        if (!ctype_digit($prefix)) {
            return false;
        }

        $maxPrefix = str_contains($address, ':') ? 128 : 32;
        $minimumPrefix = str_contains($address, ':') ? 64 : 24;

        return (int) $prefix >= $minimumPrefix && (int) $prefix <= $maxPrefix;
    }
}
