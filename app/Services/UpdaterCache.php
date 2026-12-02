<?php

namespace App\Services;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

class UpdaterCache
{
    public function store(): Repository
    {
        $store = (string) config('cache.default');

        return Cache::store($store === 'array' ? 'file' : $store);
    }
}
