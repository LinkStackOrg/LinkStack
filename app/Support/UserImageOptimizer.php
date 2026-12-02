<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\File;
use RuntimeException;

class UserImageOptimizer
{
    private const COMPRESSIBLE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];
    private const COMPRESSION_QUALITY = 82;

    public function isAvailable(): bool
    {
        return (extension_loaded('imagick') && class_exists(\Imagick::class))
            || (extension_loaded('gd') && function_exists('imagecreatefromstring'));
    }

    public function optimizeImagesLargerThan(int $thresholdBytes): int
    {
        if (!$this->isAvailable()) {
            return 0;
        }

        $userIds = array_fill_keys(
            User::query()->pluck('id')->map(static fn ($id) => (string) $id)->all(),
            true
        );
        $optimized = 0;

        foreach ([
            base_path('assets/img'),
            base_path('assets/img/background-img'),
        ] as $directory) {
            if (!File::isDirectory($directory)) {
                continue;
            }

            foreach (File::files($directory) as $file) {
                $extension = strtolower($file->getExtension());

                if (!$this->isUserImage($file->getFilename(), $userIds)
                    || !in_array($extension, self::COMPRESSIBLE_EXTENSIONS, true)
                    || $file->getSize() <= $thresholdBytes) {
                    continue;
                }

                if (!$this->canOptimizeFormat($extension)) {
                    continue;
                }

                if ($this->optimizeImage($file->getPathname())) {
                    $optimized++;
                }
            }
        }

        return $optimized;
    }

    private function isUserImage(string $filename, array $userIds): bool
    {
        if (preg_match('/^(\d+)(?:_[^.]+)?\.[^.]+$/i', $filename, $matches) !== 1) {
            return false;
        }

        return isset($userIds[$matches[1]]);
    }

    private function canOptimizeFormat(string $extension): bool
    {
        if (extension_loaded('imagick') && class_exists(\Imagick::class)) {
            return \Imagick::queryFormats(strtoupper($extension)) !== [];
        }

        return match ($extension) {
            'jpg', 'jpeg' => function_exists('imagejpeg'),
            'png' => function_exists('imagepng'),
            'webp' => function_exists('imagewebp'),
            default => false,
        };
    }

    private function optimizeImage(string $path): bool
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $temporaryPath = tempnam(dirname($path), 'linkstack-image-');

        if ($temporaryPath === false) {
            throw new RuntimeException('Unable to create a temporary image file for: ' . $path);
        }

        $temporaryImagePath = $temporaryPath . '.' . $extension;
        File::delete($temporaryPath);

        try {
            if (extension_loaded('imagick') && class_exists(\Imagick::class)) {
                $this->writeWithImagick($path, $temporaryImagePath, $extension);
            } else {
                $this->writeWithGd($path, $temporaryImagePath, $extension);
            }

            if (File::size($temporaryImagePath) >= File::size($path)) {
                return false;
            }

            $backupPath = $path . '.backup-' . bin2hex(random_bytes(6));
            if (!rename($path, $backupPath)) {
                throw new RuntimeException('Unable to stage original image for replacement: ' . $path);
            }

            if (!rename($temporaryImagePath, $path)) {
                if (!rename($backupPath, $path)) {
                    throw new RuntimeException(
                        'Unable to install optimized image or restore the original; original remains at: ' . $backupPath
                    );
                }

                throw new RuntimeException('Unable to replace image with optimized version: ' . $path);
            }

            if (!File::delete($backupPath)) {
                throw new RuntimeException('Unable to remove original image backup: ' . $backupPath);
            }

            return true;
        } finally {
            File::delete($temporaryPath);
            File::delete($temporaryImagePath);
        }
    }

    private function writeWithImagick(string $source, string $destination, string $extension): void
    {
        $image = new \Imagick($source);

        try {
            if ($image->getNumberImages() !== 1) {
                throw new RuntimeException('Skipping animated or multi-frame image: ' . $source);
            }

            if (in_array($extension, ['jpg', 'jpeg', 'webp'], true)) {
                $image->setImageCompressionQuality(self::COMPRESSION_QUALITY);
            } elseif ($extension === 'png') {
                $image->setOption('png:compression-level', '9');
                $image->setOption('png:compression-filter', '5');
            }

            if (!$image->writeImage($destination)) {
                throw new RuntimeException('Unable to encode image: ' . $source);
            }
        } finally {
            $image->clear();
            $image->destroy();
        }
    }

    private function writeWithGd(string $source, string $destination, string $extension): void
    {
        $imageData = File::get($source);
        $image = imagecreatefromstring($imageData);

        if ($image === false) {
            throw new RuntimeException('Unable to decode image: ' . $source);
        }

        try {
            if (in_array($extension, ['jpg', 'jpeg'], true)) {
                $written = imagejpeg($image, $destination, self::COMPRESSION_QUALITY);
            } elseif ($extension === 'webp' && function_exists('imagewebp')) {
                $written = imagewebp($image, $destination, self::COMPRESSION_QUALITY);
            } elseif ($extension === 'png') {
                imagealphablending($image, false);
                imagesavealpha($image, true);
                $written = imagepng($image, $destination, 9);
            } else {
                throw new RuntimeException('The GD extension cannot encode this image format: ' . $source);
            }

            if (!$written) {
                throw new RuntimeException('Unable to encode image: ' . $source);
            }
        } finally {
            imagedestroy($image);
        }
    }
}
