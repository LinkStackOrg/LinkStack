<?php

namespace App\Console\Commands;

use App\Support\UserDataCleanup;
use Illuminate\Console\Command;

class CleanupUserData extends Command
{
    protected $signature = 'linkstack:cleanup-user-data {--dry-run : List orphaned files without deleting them}';

    protected $description = 'Remove orphaned profile pictures, backgrounds, and link icons';

    public function handle(UserDataCleanup $userDataCleanup): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $counts = $userDataCleanup->cleanupOrphanedFiles($dryRun);

        foreach ($counts as $type => $count) {
            $this->line(($dryRun ? 'Would remove ' : 'Removed ') . $count . ' orphaned ' . $type . '.');
        }

        return self::SUCCESS;
    }
}
