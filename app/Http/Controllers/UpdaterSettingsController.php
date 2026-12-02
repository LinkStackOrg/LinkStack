<?php

namespace App\Http\Controllers;

use App\Services\LinkStackTelemetry;
use GeoSot\EnvEditor\Facades\EnvEditor;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Illuminate\View\View;
use Throwable;

class UpdaterSettingsController extends Controller
{
    public function index(): View
    {
        return view('panel.updater-settings');
    }

    public function update(Request $request): RedirectResponse
    {
        $telemetryWasEnabled = filter_var(config('updater.telemetry_enabled'), FILTER_VALIDATE_BOOLEAN);
        $validated = $request->validate([
            'automatic_updates' => ['required', 'boolean'],
            'telemetry_enabled' => ['required', 'boolean'],
        ]);

        $telemetryEnabled = (bool) $validated['telemetry_enabled'];
        $this->writeEnvironmentValue(
            'AUTO_UPDATE_ENABLED',
            $validated['automatic_updates'] ? 'true' : 'false',
        );
        $this->writeEnvironmentValue(
            'LINKSTACK_TELEMETRY_ENABLED',
            $telemetryEnabled ? 'true' : 'false',
        );
        $this->writeEnvironmentValue(
            'LINKSTACK_TELEMETRY_REVISION',
            $telemetryEnabled ? LinkStackTelemetry::DISCLOSURE_REVISION : '',
        );
        $this->clearConfigCache();

        $warning = null;
        try {
            $registration = app(\App\Services\TelemetryRegistrationService::class);
            if ($telemetryEnabled) {
                $registration->register($request->getHost());
            } elseif ($telemetryWasEnabled) {
                $registration->unregister($request->getHost());
            }
        } catch (Throwable $exception) {
            report($exception);
            $warning = $telemetryEnabled
                ? 'Your local opt-in was saved, but registry enrollment failed. Check connectivity and save again to retry.'
                : 'Telemetry is disabled locally, but the registry could not confirm removal. The record will expire after 60 days without a successful check-in.';
        }

        $redirect = redirect()->route('updater.settings')->with('status', 'Updater settings saved.');
        return $warning ? $redirect->with('warning', $warning) : $redirect;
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
            throw new RuntimeException('Could not refresh the cached updater settings.');
        }
    }
}
