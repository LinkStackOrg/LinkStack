<?php

namespace App\Services;

use GeoSot\EnvEditor\Facades\EnvEditor;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

class UpdaterNudgeGate
{
    private const ACTIVE_KEY = 'linkstack_updater_nudge_active';
    private const RATE_LIMIT_KEY = 'linkstack_updater_nudge_rate_limit';
    private const RATE_LIMIT_SECONDS = 2;

    public function allowNudge(): bool
    {
        if ($this->usesRedis()) {
            try {
                return Cache::store('redis')->add(
                    self::RATE_LIMIT_KEY,
                    true,
                    self::RATE_LIMIT_SECONDS,
                );
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $this->allowUsingFileLock();
    }

    public function mayHaveWork(): bool
    {
        if ($this->usesRedis()) {
            try {
                $active = Cache::store('redis')->get(self::ACTIVE_KEY);
                if ($active === true) {
                    return true;
                }
                if ($active === false) {
                    return $this->environmentSuggestsWork() || $this->hasLegacyHandoff();
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $this->environmentSuggestsWork() || $this->hasLegacyHandoff();
    }

    public function setActive(bool $active): void
    {
        if (!$this->usesRedis()) {
            return;
        }

        try {
            if ($active) {
                Cache::store('redis')->forever(self::ACTIVE_KEY, true);
            } else {
                Cache::store('redis')->forever(self::ACTIVE_KEY, false);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function environmentSuggestsWork(): bool
    {
        if (!EnvEditor::keyExists('UPDATER_WORKER_STATE')) {
            return false;
        }

        $state = strtolower(trim((string) EnvEditor::getKey('UPDATER_WORKER_STATE')));

        return in_array($state, [
            'preparing',
            'updating',
            'finishing',
            'retry',
            'force',
            'ignore errors force overwrite',
            'ignore_errors_force_overwrite',
        ], true);
    }

    private function hasLegacyHandoff(): bool
    {
        return file_exists(base_path('backups/CANUPDATE'));
    }

    private function usesRedis(): bool
    {
        return config('cache.default') === 'redis'
            && config('cache.stores.redis.driver') === 'redis';
    }

    private function allowUsingFileLock(): bool
    {
        $path = storage_path('framework/cache/updater-nudge-rate-limit.lock');
        $handle = fopen($path, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Could not open the updater nudge rate-limit lock.');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('Could not lock the updater nudge rate-limit file.');
            }

            rewind($handle);
            $lastNudge = (float) stream_get_contents($handle);
            $now = microtime(true);
            if ($now - $lastNudge < self::RATE_LIMIT_SECONDS) {
                return false;
            }

            rewind($handle);
            if (!ftruncate($handle, 0) || fwrite($handle, (string) $now) === false || !fflush($handle)) {
                throw new RuntimeException('Could not update the updater nudge rate-limit file.');
            }

            return true;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
