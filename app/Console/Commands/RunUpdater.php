<?php

namespace App\Console\Commands;

use App\Services\UpdaterRunService;
use Illuminate\Console\Command;

class RunUpdater extends Command
{
    protected $signature = 'linkstack:update';

    protected $description = 'Start or resume the LinkStack updater';

    public function handle(UpdaterRunService $updater): int
    {
        $run = $updater->currentRun() ?? $updater->start();
        $run = $updater->runToCompletion() ?? $run;

        $this->line($run->message ?? 'No updater run is available.');

        return in_array($run->status, ['failed', 'cancelled'], true) ? self::FAILURE : self::SUCCESS;
    }
}
