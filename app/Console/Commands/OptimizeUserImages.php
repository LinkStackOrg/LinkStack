<?php

namespace App\Console\Commands;

use App\Support\UserImageOptimizer;
use Illuminate\Console\Command;

class OptimizeUserImages extends Command
{
    protected $signature = 'linkstack:optimize-user-images {--threshold=2048 : Only optimize images larger than this size in KB}';

    protected $description = 'Compress large user profile pictures and background images';

    public function handle(UserImageOptimizer $userImageOptimizer): int
    {
        $thresholdKilobytes = filter_var($this->option('threshold'), FILTER_VALIDATE_INT);

        if ($thresholdKilobytes === false || $thresholdKilobytes < 1) {
            $this->error('The threshold must be a positive number of kilobytes.');
            return self::FAILURE;
        }

        if (!$userImageOptimizer->isAvailable()) {
            $this->warn('Image optimization skipped: install either the Imagick or GD PHP extension.');
            return self::SUCCESS;
        }

        $optimized = $userImageOptimizer->optimizeImagesLargerThan($thresholdKilobytes * 1024);
        $this->info('Optimized ' . $optimized . ' user image(s) larger than ' . $thresholdKilobytes . ' KB.');

        return self::SUCCESS;
    }
}
