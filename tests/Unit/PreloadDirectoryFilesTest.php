<?php

namespace Tests\Unit;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Redis;

/**
 * config/app.php declares a global function, so each boot needs a fresh process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class PreloadDirectoryFilesTest extends TestCase
{
    private $directory;

    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists('Redis')) {
            $this->markTestSkipped('The redis extension is not loaded.');
        }

        $this->directory = sys_get_temp_dir().'/'.uniqid('linkstack_', true);
        File::makeDirectory($this->directory);
        File::put($this->directory.'/avatar.png', '');
    }

    protected function tearDown(): void
    {
        if ($this->directory) {
            File::deleteDirectory($this->directory);
        }

        parent::tearDown();
    }

    public function test_redis_is_not_used_when_it_is_not_the_cache_driver()
    {
        config(['cache.default' => 'array']);
        Redis::shouldReceive('get')->never();
        Redis::shouldReceive('setex')->never();

        $this->assertContains('avatar.png', preloadDirectoryFiles($this->directory, 'test_files'));
    }

    public function test_redis_is_used_when_it_is_the_cache_driver()
    {
        config(['cache.default' => 'redis']);
        Redis::shouldReceive('get')->once()->with('test_files')->andReturn(null);
        Redis::shouldReceive('setex')->once();

        $this->assertContains('avatar.png', preloadDirectoryFiles($this->directory, 'test_files'));
    }
}
