<?php

namespace App\Support;

use App\Models\Link;
use App\Models\User;
use Illuminate\Support\Facades\File;
use RuntimeException;

class UserDataCleanup
{
    public function deleteUserData(User $user): void
    {
        $linkIds = Link::where('user_id', $user->id)->pluck('id');

        foreach ($linkIds as $linkId) {
            $this->deleteFilesForId(base_path('assets/favicon/icons'), (string) $linkId);
        }

        $this->deleteFilesForId(base_path('assets/img'), (string) $user->id, true);
        $this->deleteFilesForId(base_path('assets/img/background-img'), (string) $user->id, true);

        Link::where('user_id', $user->id)->delete();
    }

    public function cleanupOrphanedFiles(bool $dryRun = false): array
    {
        $users = User::query()
            ->select('id', 'block')
            ->get()
            ->reject(static fn (User $user) => config('app.delete_user_data_on_block', true)
                && $user->block === 'yes');

        $userIds = array_fill_keys(
            $users->pluck('id')->map(static fn ($id) => (string) $id)->all(),
            true
        );
        $activeUserIds = $users->pluck('id')->all();
        $linkIds = array_fill_keys(
            Link::query()
                ->whereIn('user_id', $activeUserIds)
                ->pluck('id')
                ->map(static fn ($id) => (string) $id)
                ->all(),
            true
        );

        return [
            'profile pictures' => $this->deleteOrphanedFiles(
                base_path('assets/img'),
                '/^(\d+)(?:_[^.]+)?\.[^.]+$/i',
                $userIds,
                $dryRun
            ),
            'background images' => $this->deleteOrphanedFiles(
                base_path('assets/img/background-img'),
                '/^(\d+)(?:_[^.]+)?\.[^.]+$/i',
                $userIds,
                $dryRun
            ),
            'link icons' => $this->deleteOrphanedFiles(
                base_path('assets/favicon/icons'),
                '/^(\d+)\.[^.]+$/i',
                $linkIds,
                $dryRun
            ),
        ];
    }

    private function deleteOrphanedFiles(string $directory, string $pattern, array $activeIds, bool $dryRun): int
    {
        if (!File::isDirectory($directory)) {
            return 0;
        }

        $deleted = 0;

        foreach (File::files($directory) as $file) {
            if (preg_match($pattern, $file->getFilename(), $matches) !== 1) {
                continue;
            }

            if (isset($activeIds[$matches[1]])) {
                continue;
            }

            if (!$dryRun && !File::delete($file->getPathname())) {
                throw new RuntimeException('Unable to delete orphaned user data file: ' . $file->getPathname());
            }

            $deleted++;
        }

        return $deleted;
    }

    private function deleteFilesForId(string $directory, string $id, bool $includeTimestamp = false): void
    {
        if (!File::isDirectory($directory)) {
            return;
        }

        $suffixPattern = $includeTimestamp ? '(?:_[^.]+)?' : '';
        $pattern = '/^' . preg_quote($id, '/') . $suffixPattern . '\.[^.]+$/i';

        foreach (File::files($directory) as $file) {
            if (preg_match($pattern, $file->getFilename()) !== 1) {
                continue;
            }

            if (!File::delete($file->getPathname())) {
                throw new RuntimeException('Unable to delete user data file: ' . $file->getPathname());
            }
        }
    }
}
