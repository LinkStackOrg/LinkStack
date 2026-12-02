<?php

namespace Tests\Feature;

use App\Services\UpdaterRunService;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class UpdaterAccessTest extends TestCase
{
    public function test_update_status_is_not_available_to_guests(): void
    {
        $this->getJson('/update/status')->assertUnauthorized();
    }

    public function test_update_worker_nudge_is_available_to_guests(): void
    {
        $updater = \Mockery::mock(UpdaterRunService::class);
        $updater->shouldReceive('nudgeWorker')->once();
        $this->app->instance(UpdaterRunService::class, $updater);

        $this->postJson('/update/nudge')->assertNoContent();

        $middleware = app('router')->gatherRouteMiddleware(
            Route::getRoutes()->getByName('updater.nudge'),
        );
        $this->assertNotContains(StartSession::class, $middleware);
        $this->assertNotContains(VerifyCsrfToken::class, $middleware);
    }

    public function test_update_worker_endpoint_is_not_available_to_guests(): void
    {
        $this->postJson('/update/work')->assertUnauthorized();
    }

    public function test_update_start_is_not_available_to_guests(): void
    {
        $this->postJson('/update/start')->assertUnauthorized();
    }

    public function test_automatic_update_check_is_not_available_to_guests(): void
    {
        $this->postJson('/update/auto-check')->assertUnauthorized();
    }
}
