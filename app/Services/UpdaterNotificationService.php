<?php

namespace App\Services;

use App\Models\UpdaterRun;
use Illuminate\Support\Facades\Mail;
use Throwable;

class UpdaterNotificationService
{
    public function automaticStarted(UpdaterRun $run): void
    {
        $version = $this->safeVersion($run->target_version);
        $this->send(
            'Automatic LinkStack update started: ' . $version,
            "An automatic LinkStack update has started.\n\n"
                . "Target version: {$version}\n"
                . "Run ID: {$run->id}\n"
                . 'Status: ' . config('app.url'),
        );
    }

    public function completed(UpdaterRun $run): void
    {
        $version = $this->safeVersion($run->target_version);
        $this->send(
            'LinkStack update completed: ' . $version,
            "A LinkStack update completed successfully.\n\n"
                . "Installed version: {$version}\n"
                . "Run ID: {$run->id}\n"
                . 'Status: ' . config('app.url'),
        );
    }

    public function failed(UpdaterRun $run): void
    {
        $version = $this->safeVersion($run->target_version);
        $stage = preg_replace('/[^a-z0-9_-]/i', '', (string) $run->failed_stage);
        $this->send(
            'LinkStack update failed: ' . $version,
            "A LinkStack update failed and requires administrator attention.\n\n"
                . "Target version: {$version}\n"
                . "Failed stage: {$stage}\n"
                . "Run ID: {$run->id}\n"
                . 'Status: ' . config('app.url'),
        );
    }

    private function send(string $subject, string $body): void
    {
        $recipient = trim((string) config('updater.admin_email', ''));
        if (
            config('mail.default') !== 'smtp'
            || trim((string) config('mail.mailers.smtp.host', '')) === ''
            || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
        ) {
            return;
        }

        try {
            Mail::raw($body, function ($message) use ($recipient, $subject) {
                $message->to($recipient)->subject($subject);
                $fromAddress = (string) (
                    config('mail.mailers.smtp.from.address')
                    ?: config('mail.mailers.smtp.username', '')
                );
                if (filter_var($fromAddress, FILTER_VALIDATE_EMAIL) !== false) {
                    $message->from(
                        $fromAddress,
                        (string) config('mail.mailers.smtp.from.name', ''),
                    );
                }
            });
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function safeVersion(string $version): string
    {
        return str_replace(["\r", "\n"], '', $version);
    }
}
