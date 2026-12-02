<?php

namespace Tests\Unit;

use App\Models\UpdaterRun;
use App\Services\UpdaterNotificationService;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class UpdaterNotificationServiceTest extends TestCase
{
    public function test_it_sends_to_admin_when_smtp_is_configured(): void
    {
        config([
            'updater.admin_email' => 'admin@example.org',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.org',
        ]);
        Mail::shouldReceive('raw')->once();

        app(UpdaterNotificationService::class)->automaticStarted(new UpdaterRun([
            'id' => 'run-id',
            'target_version' => '5.0.0',
        ]));
    }

    public function test_it_does_not_send_without_a_configured_smtp_mailer(): void
    {
        config([
            'updater.admin_email' => 'admin@example.org',
            'mail.default' => 'log',
            'mail.mailers.smtp.host' => 'smtp.example.org',
        ]);
        Mail::shouldReceive('raw')->never();

        app(UpdaterNotificationService::class)->automaticStarted(new UpdaterRun([
            'id' => 'run-id',
            'target_version' => '5.0.0',
        ]));
    }
}
