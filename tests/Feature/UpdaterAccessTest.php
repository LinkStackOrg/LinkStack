<?php

namespace Tests\Feature;

use Tests\TestCase;

class UpdaterAccessTest extends TestCase
{
    public function test_update_status_is_not_available_to_guests(): void
    {
        $this->getJson('/update/status')->assertUnauthorized();
    }

    public function test_update_worker_is_not_available_to_guests(): void
    {
        $this->postJson('/update/work')->assertUnauthorized();
    }

    public function test_update_start_is_not_available_to_guests(): void
    {
        $this->postJson('/update/start')->assertUnauthorized();
    }
}
