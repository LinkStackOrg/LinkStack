<?php

namespace App\Services;

use GeoSot\EnvEditor\Facades\EnvEditor;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TelemetryRegistrationService
{
    public function register(string $domain): void
    {
        $domain = strtolower(trim($domain));
        if ($domain === '' || filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            throw new RuntimeException('A valid instance domain is required for telemetry registration.');
        }

        $server = rtrim((string) config('updater.telemetry_server'), '/');
        $this->validateServerUrl($server);
        $response = Http::connectTimeout(2)
            ->timeout(5)
            ->withOptions(['allow_redirects' => false])
            ->acceptJson()
            ->post($server . '/register', [
                'domain' => $domain,
                'disclosure_revision' => LinkStackTelemetry::DISCLOSURE_REVISION,
            ]);
        $response->throw();
        if (!$response->successful()) {
            throw new RuntimeException('The telemetry registry returned an unsuccessful registration response.');
        }

        $challenge = (string) $response->json('challenge', '');
        $callbackSecret = (string) $response->json('callback_secret', '');
        if (
            preg_match('/^[A-Za-z0-9_-]{32,128}$/', $challenge) !== 1
            || preg_match('/^[A-Za-z0-9_-]{32,128}$/', $callbackSecret) !== 1
        ) {
            throw new RuntimeException('The telemetry registry returned an invalid challenge or callback credential.');
        }

        app(UpdaterCache::class)->store()->put($this->challengeKey($challenge), $domain, 600);
        $this->writeEnvironmentValue('LINKSTACK_TELEMETRY_DOMAIN', $domain);
        $this->writeEnvironmentValue('UPDATER_CALLBACK_SECRET', $callbackSecret);
        $this->clearConfigCache();
    }

    public function unregister(string $domain): void
    {
        if (!EnvEditor::keyExists('UPDATER_CALLBACK_SECRET')) {
            if (
                EnvEditor::keyExists('LINKSTACK_TELEMETRY_DOMAIN')
                && !EnvEditor::deleteKey('LINKSTACK_TELEMETRY_DOMAIN')
            ) {
                throw new RuntimeException('The local telemetry domain could not be removed.');
            }
            return;
        }

        if (EnvEditor::keyExists('LINKSTACK_TELEMETRY_DOMAIN')) {
            $domain = (string) EnvEditor::getKey('LINKSTACK_TELEMETRY_DOMAIN');
        }
        $server = rtrim((string) config('updater.telemetry_server'), '/');
        $this->validateServerUrl($server);
        $secret = (string) EnvEditor::getKey('UPDATER_CALLBACK_SECRET');
        $response = Http::connectTimeout(2)
            ->timeout(5)
            ->withOptions(['allow_redirects' => false])
            ->withToken($secret)
            ->delete($server . '/' . rawurlencode(strtolower($domain)));
        if ($response->status() !== 404) {
            $response->throw();
        }
        if (!$response->successful() && $response->status() !== 404) {
            throw new RuntimeException('The telemetry registry did not confirm instance removal.');
        }

        if (!EnvEditor::deleteKey('UPDATER_CALLBACK_SECRET')) {
            throw new RuntimeException('The local updater callback credential could not be removed.');
        }
        if (EnvEditor::keyExists('LINKSTACK_TELEMETRY_DOMAIN') && !EnvEditor::deleteKey('LINKSTACK_TELEMETRY_DOMAIN')) {
            throw new RuntimeException('The local telemetry domain could not be removed.');
        }
        $this->clearConfigCache();
    }

    public function challengeKey(string $challenge): string
    {
        return 'linkstack_telemetry_challenge:' . hash('sha256', $challenge);
    }

    private function validateServerUrl(string $url): void
    {
        $parts = parse_url($url);
        if (
            !is_array($parts)
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            throw new RuntimeException('The telemetry registry URL must be HTTPS and must not contain credentials.');
        }
    }

    private function writeEnvironmentValue(string $key, string $value): void
    {
        $saved = EnvEditor::keyExists($key)
            ? EnvEditor::editKey($key, $value)
            : EnvEditor::addKey($key, $value);
        if (!$saved) {
            throw new RuntimeException('Could not save the ' . $key . ' setting.');
        }
    }

    private function clearConfigCache(): void
    {
        if (app()->configurationIsCached() && Artisan::call('config:clear') !== 0) {
            throw new RuntimeException('Could not refresh the cached telemetry credentials.');
        }
    }
}
