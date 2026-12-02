<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class UpdaterSelfUpdater
{
    public function refresh(): void
    {
        $server = env('JOIN_BETA', false)
            ? env('BETA_PRE_UPDATE_SERVER', 'https://pre-update.linkstack.org/beta/')
            : env('PRE_UPDATE_SERVER', 'https://pre-update.linkstack.org/');
        $url = rtrim($server, '/') . '/update';

        $response = Http::timeout(20)->get($url);
        $response->throw();

        $source = $response->body();
        if (
            $source === ''
            || !str_contains($source, "@extends('layouts.updater')")
            || !str_contains($source, "route('updater.status')")
            || !str_contains($source, "route('updater.work')")
        ) {
            throw new RuntimeException('The updater refresh server did not return a compatible background updater.');
        }

        $destination = resource_path('views/update.blade.php');
        $temporary = $destination . '.refresh';

        if (file_put_contents($temporary, $source, LOCK_EX) === false) {
            throw new RuntimeException('Could not write the refreshed updater page.');
        }

        if (!rename($temporary, $destination)) {
            @unlink($temporary);
            throw new RuntimeException('Could not install the refreshed updater page.');
        }
    }
}
