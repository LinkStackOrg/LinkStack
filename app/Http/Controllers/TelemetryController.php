<?php

namespace App\Http\Controllers;

use App\Services\LinkStackTelemetry;
use App\Services\TelemetryRegistrationService;
use App\Services\TrustedUpdaterIpAllowlist;
use App\Services\UpdaterCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class TelemetryController extends Controller
{
    public function license(): Response
    {
        $license = file_get_contents(base_path('LICENSE'));
        if ($license === false) {
            throw new RuntimeException('The bundled license file could not be read.');
        }

        return response(
            "LinkStack\nCopyright (C) Julian Prieber\n\n" . $license,
            200,
            ['Content-Type' => 'text/plain; charset=UTF-8'],
        );
    }

    public function disclosure(): Response
    {
        $path = base_path('privacy.yml');
        if (!is_file($path)) {
            throw new RuntimeException('The bundled telemetry disclosure is missing.');
        }

        return response()->file($path, ['Content-Type' => 'text/yaml; charset=UTF-8']);
    }

    public function telemetry(
        Request $request,
        TrustedUpdaterIpAllowlist $allowlist,
        LinkStackTelemetry $telemetry,
        TelemetryRegistrationService $registration,
    ): JsonResponse {
        $cache = app(UpdaterCache::class)->store();
        if (!$cache->add('telemetry-response:' . hash('sha256', (string) $request->ip()), true, 2)) {
            abort(429);
        }
        if (!$allowlist->allows((string) $request->ip())) {
            abort(404);
        }
        if (
            !filter_var(config('updater.telemetry_enabled'), FILTER_VALIDATE_BOOLEAN)
            || config('updater.telemetry_revision') !== LinkStackTelemetry::DISCLOSURE_REVISION
        ) {
            abort(410);
        }

        $challenge = (string) $request->query('challenge', '');
        abort_unless(preg_match('/^[A-Za-z0-9_-]{32,128}$/', $challenge) === 1, 422);
        $challengeKey = $registration->challengeKey($challenge);
        $registeredDomain = $cache->get($challengeKey);
        abort_unless(is_string($registeredDomain) && $registeredDomain !== '', 422);
        abort_unless(hash_equals($registeredDomain, strtolower($request->getHost())), 404);
        $payload = $telemetry->payload(strtolower($request->getHost()), $challenge);
        abort_unless(
            $cache->add('linkstack_telemetry_challenge_used:' . hash('sha256', $challenge), true, 600),
            409,
        );
        $cache->forget($challengeKey);

        return response()->json(
            $payload,
            200,
            ['Cache-Control' => 'no-store, private'],
        );
    }

    public function trigger(
        Request $request,
        TrustedUpdaterIpAllowlist $allowlist,
        \App\Services\UpdaterRunService $updater,
    ): Response {
        $cache = app(UpdaterCache::class)->store();
        if (!$cache->add('updater-callback-rate:' . hash('sha256', (string) $request->ip()), true, 6)) {
            abort(429);
        }

        if (!$allowlist->allows((string) $request->ip())) {
            abort(404);
        }

        $secret = (string) config('updater.callback_secret', '');
        $timestamp = (string) $request->header('X-LinkStack-Timestamp', '');
        $nonce = (string) $request->header('X-LinkStack-Nonce', '');
        $signature = (string) $request->header('X-LinkStack-Signature', '');
        if (
            $secret === ''
            || !ctype_digit($timestamp)
            || abs(time() - (int) $timestamp) > 300
            || preg_match('/^[A-Za-z0-9_-]{24,128}$/', $nonce) !== 1
        ) {
            abort(401);
        }

        $expected = hash_hmac(
            'sha256',
            $timestamp . "\n" . $nonce . "\n" . $request->getContent(),
            $secret,
        );
        if (!hash_equals($expected, $signature)) {
            abort(401);
        }

        if (!$cache->add('updater-callback-nonce:' . hash('sha256', $nonce), true, 300)) {
            abort(409);
        }

        abort_unless(
            filter_var(config('updater.automatic'), FILTER_VALIDATE_BOOLEAN)
            && filter_var(config('updater.telemetry_enabled'), FILTER_VALIDATE_BOOLEAN)
            && config('updater.telemetry_revision') === LinkStackTelemetry::DISCLOSURE_REVISION,
            404,
        );

        $run = $updater->checkAndStartAutomatically(true);
        if ($run !== null) {
            $updater->workNext($run);
        }

        return response()->noContent();
    }
}
