<?php

namespace App\Services;

use App\Models\Link;
use App\Models\Page;
use App\Models\UpdaterRun;
use Database\Seeders\ButtonSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Database\QueryException;
use RuntimeException;
use Throwable;
use GeoSot\EnvEditor\Facades\EnvEditor;
use ZipArchive;

class UpdaterRunService
{
    private const ACTIVE_KEY = 'active';
    private const STAGES = [
        'backup' => 10,
        'preparing' => 25,
        'downloading' => 40,
        'extracting' => 55,
        'migrating' => 70,
        'finishing' => 85,
        'completed' => 100,
    ];

    public function versions(): array
    {
        $this->ensurePersistence();
        $isBeta = filter_var(env('JOIN_BETA', false), FILTER_VALIDATE_BOOLEAN);
        $versionService = app(VersionService::class);
        $installed = $versionService->installed();
        $stable = $versionService->latest('stable');
        $beta = $versionService->latest('beta');

        $target = $isBeta ? $beta : $stable;
        $alreadyInstalled = UpdaterRun::where('target_version', $target)
            ->where('status', 'completed')
            ->exists();

        return [
            'installed' => $installed,
            'stable' => $stable,
            'beta' => $beta,
            'channel' => $isBeta ? 'beta' : 'stable',
            'target' => $target,
            'available' => !$alreadyInstalled && version_compare($target, $installed, '>'),
        ];
    }

    public function checkAndStartAutomatically(bool $requireTelemetryOptIn = false): ?UpdaterRun
    {
        if (!filter_var(config('updater.automatic'), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }
        if (
            $requireTelemetryOptIn
            && (
                !filter_var(config('updater.telemetry_enabled'), FILTER_VALIDATE_BOOLEAN)
                || config('updater.telemetry_revision') !== LinkStackTelemetry::DISCLOSURE_REVISION
            )
        ) {
            return null;
        }

        $cache = app(UpdaterCache::class)->store();
        if ($cache->has('linkstack_auto_update_last_check')) {
            return $requireTelemetryOptIn ? $this->currentRun() : null;
        }
        if (!$cache->add('linkstack_auto_update_check_lock', true, 60)) {
            return $requireTelemetryOptIn ? $this->currentRun() : null;
        }

        try {
            $active = $this->currentRun();
            if ($active) {
                $cache->put('linkstack_auto_update_last_check', true, 21600);
                return $active;
            }

            $versions = $this->versions();
            $cache->put('linkstack_auto_update_last_check', true, 21600);
            if (!$versions['available']) {
                return null;
            }

            return $this->startWithVersions($versions);
        } catch (Throwable $exception) {
            $cache->forget('linkstack_auto_update_last_check');
            throw $exception;
        } finally {
            $cache->forget('linkstack_auto_update_check_lock');
        }
    }

    public function currentRun(): ?UpdaterRun
    {
        $this->ensurePersistence();
        $this->importLegacyHandoff();
        $this->reconcileEnvironmentState();

        return UpdaterRun::where('active_key', self::ACTIVE_KEY)->first();
    }

    public function start(): UpdaterRun
    {
        return $this->startWithVersions(null);
    }

    private function startWithVersions(?array $knownVersions): UpdaterRun
    {
        $this->ensurePersistence();
        $this->importLegacyHandoff();
        $this->reconcileEnvironmentState();

        $active = UpdaterRun::where('active_key', self::ACTIVE_KEY)->first();
        if ($active) {
            return $active;
        }

        $versions = $knownVersions ?? $this->versions();
        if (!$versions['available']) {
            throw new RuntimeException('There is no newer version available.');
        }
        if (UpdaterRun::where('target_version', $versions['target'])->where('status', 'completed')->exists()) {
            throw new RuntimeException('This version has already been installed.');
        }

        try {
            [$run, $created] = DB::transaction(function () use ($versions) {
                $active = UpdaterRun::where('active_key', self::ACTIVE_KEY)->first();
                if ($active) {
                    return [$active, false];
                }

                return [UpdaterRun::create([
                    'id' => (string) Str::uuid(),
                    'target_version' => $versions['target'],
                    'installed_version' => $versions['installed'],
                    'channel' => $versions['channel'],
                    'status' => 'running',
                    'stage' => 'self_update',
                    'progress' => 0,
                    'message' => 'Refreshing updater code before starting the update.',
                    'active_key' => self::ACTIVE_KEY,
                    'worker_token' => (string) Str::uuid(),
                    'worker_expires_at' => now()->addMinutes(5),
                    'started_at' => now(),
                ]), true];
            });
        } catch (QueryException $exception) {
            $run = UpdaterRun::where('active_key', self::ACTIVE_KEY)->first();
            if (!$run) {
                throw $exception;
            }
            $created = false;
        }

        if (!$created) {
            return $run;
        }

        $this->writeEnvironmentState('preparing');

        try {
            set_time_limit(0);
            app(UpdaterSelfUpdater::class)->refresh();
            $run->update([
                'stage' => 'backup',
                'progress' => self::STAGES['backup'],
                'message' => 'Updater refreshed. Waiting for the first update step.',
                'worker_token' => null,
                'worker_expires_at' => null,
            ]);
            $this->writeEnvironmentState('preparing');
            if ($knownVersions !== null) {
                $startedRun = $run->fresh();
                if ($startedRun) {
                    app(UpdaterNotificationService::class)->automaticStarted($startedRun);
                }
            }
        } catch (Throwable $exception) {
            $this->fail($run, $exception);
        }

        return $run->fresh();
    }

    public function workNext(?UpdaterRun $run = null): ?UpdaterRun
    {
        $run ??= $this->currentRun();
        if (!$run || in_array($run->status, ['failed', 'completed', 'cancelled'], true)) {
            return $run;
        }

        $token = (string) Str::uuid();
        $claimed = UpdaterRun::whereKey($run->id)
            ->where('active_key', self::ACTIVE_KEY)
            ->where(function ($query) {
                $query->whereNull('worker_expires_at')->orWhere('worker_expires_at', '<', now());
            })
            ->update([
                'worker_token' => $token,
                'worker_expires_at' => now()->addMinutes(30),
                'status' => 'running',
            ]);

        if ($claimed !== 1) {
            return $run->fresh();
        }

        $run = $run->fresh();
        try {
            set_time_limit(0);
            $this->writeEnvironmentState($this->environmentStage($run->stage));
            $nextStage = $this->performStage($run);
            $this->completeStage($run, $nextStage, $token);
        } catch (Throwable $exception) {
            $this->fail($run, $exception, $token);
        }

        return $run->fresh();
    }

    public function nudgeWorker(): void
    {
        $nudgeGate = app(UpdaterNudgeGate::class);
        if (!$nudgeGate->allowNudge() || !$nudgeGate->mayHaveWork()) {
            return;
        }

        $run = $this->currentRun();
        $hasWork = $run && !in_array($run->status, ['failed', 'completed', 'cancelled'], true);
        $nudgeGate->setActive((bool) $hasWork);
        if (!$hasWork) {
            return;
        }

        $this->workNext($run);
    }

    public function runToCompletion(): ?UpdaterRun
    {
        $run = $this->currentRun();
        while ($run && $run->status === 'running') {
            $previousStage = $run->stage;
            $run = $this->workNext();
            if ($run && $run->stage === $previousStage && $run->worker_expires_at?->isFuture()) {
                break;
            }
        }

        return $run;
    }

    private function performStage(UpdaterRun $run): string
    {
        return match ($run->stage) {
            'self_update' => $this->refreshUpdater(),
            'backup' => $this->backup($run),
            'preparing' => $this->prepareLegacySchema($run),
            'downloading' => $this->download($run),
            'extracting' => $this->extract($run),
            'migrating' => $this->migrate(),
            'finishing' => $this->finish($run),
            default => throw new RuntimeException('The updater reached an unknown stage: ' . $run->stage),
        };
    }

    private function refreshUpdater(): string
    {
        app(UpdaterSelfUpdater::class)->refresh();

        return 'backup';
    }

    private function backup(UpdaterRun $run): string
    {
        if (!filter_var(env('SKIP_UPDATE_BACKUP', false), FILTER_VALIDATE_BOOLEAN)) {
            foreach (['backup:clean', 'backup:run'] as $command) {
                $options = ['--disable-notifications' => true];
                if ($command === 'backup:run') {
                    $options['--only-files'] = true;
                }

                $exitCode = Artisan::call($command, $options);
                if ($exitCode !== 0) {
                    throw new RuntimeException(Artisan::output() ?: "Backup command {$command} failed with exit code {$exitCode}.");
                }
            }
        }

        if (file_put_contents(base_path('backups/CANUPDATE'), '') === false) {
            throw new RuntimeException('Could not create the updater handoff marker.');
        }

        return 'preparing';
    }

    private function prepareLegacySchema(UpdaterRun $run): string
    {
        $installed = $run->installed_version ?? '0.0.0';

        if (version_compare($installed, '4.0.0', '<')) {
            $marker = base_path('storage/RSTAC');
            if (!file_exists($marker) && file_put_contents($marker, '') === false) {
                throw new RuntimeException('Could not prepare the legacy advanced configuration migration.');
            }
        }

        if (version_compare($installed, '4.8.1', '<')) {
            if (!Schema::hasColumn('links', 'type')) {
                Schema::table('links', function (Blueprint $table) {
                    $table->string('type')->nullable();
                });
            }
            if (!Schema::hasColumn('links', 'type_params')) {
                Schema::table('links', function (Blueprint $table) {
                    $table->text('type_params')->nullable();
                });
            }

            DB::table('links')->orderBy('id')->chunk(200, function ($links) {
                foreach ($links as $link) {
                    $type = match ((string) $link->button_id) {
                        '1', '2' => 'link',
                        '43' => 'spacer',
                        '42' => 'heading',
                        '93' => 'text',
                        '44' => 'telephone',
                        '6' => 'email',
                        '96' => 'vcard',
                        default => null,
                    };
                    if ($type === null) {
                        continue;
                    }

                    $values = ['type' => $type];
                    if (in_array($type, ['spacer', 'heading', 'text'], true)) {
                        $values['type_params'] = json_encode(['custom_html' => true]);
                    }
                    DB::table('links')->where('id', $link->id)->update($values);
                }
            });
        }

        return 'downloading';
    }

    private function download(UpdaterRun $run): string
    {
        $server = $run->channel === 'beta'
            ? rtrim(env('BETA_SERVER', 'https://beta.linkstack.org/'), '/') . '/'
            : rtrim(env('UPDATE_SERVER', 'https://update.linkstack.org/'), '/') . '/';
        $path = storage_path('update.zip');
        $response = Http::timeout(120)
            ->withOptions(['sink' => $path])
            ->get($server . rawurlencode($run->target_version) . '.zip');
        $response->throw();

        if (!is_file($path) || filesize($path) === 0) {
            throw new RuntimeException('The downloaded update archive is empty or could not be saved.');
        }

        return 'extracting';
    }

    private function extract(UpdaterRun $run): string
    {
        $path = storage_path('update.zip');
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Could not open the downloaded update archive.');
        }

        try {
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = str_replace('\\', '/', (string) $zip->getNameIndex($index));
                if (str_contains($name, "\0") || str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name)) {
                    throw new RuntimeException('The update archive contains an unsafe path.');
                }
                foreach (explode('/', $name) as $segment) {
                    if ($segment === '..') {
                        throw new RuntimeException('The update archive contains an unsafe path.');
                    }
                }

                $operatingSystem = 0;
                $attributes = 0;
                if (
                    $zip->getExternalAttributesIndex($index, $operatingSystem, $attributes)
                    && $operatingSystem === ZipArchive::OPSYS_UNIX
                    && (($attributes >> 16) & 0170000) === 0120000
                ) {
                    throw new RuntimeException('The update archive contains an unsafe symbolic link.');
                }
            }

            if (!$zip->extractTo(base_path())) {
                throw new RuntimeException('Could not extract the update archive.');
            }
        } finally {
            $zip->close();
        }

        if (file_exists($path) && !unlink($path)) {
            throw new RuntimeException('Could not remove the downloaded update archive.');
        }

        return 'migrating';
    }

    private function migrate(): string
    {
        $exitCode = Artisan::call('migrate', ['--force' => true]);
        if ($exitCode !== 0) {
            throw new RuntimeException(Artisan::output() ?: "Database migrations failed with exit code {$exitCode}.");
        }

        return 'finishing';
    }

    private function finish(UpdaterRun $run): string
    {
        $this->applyLegacyFinishingTasks();
        $this->rebuildButtonCatalog();

        $exitCode = Artisan::call('view:clear');
        if ($exitCode !== 0) {
            throw new RuntimeException(Artisan::output() ?: 'Could not clear compiled views.');
        }

        $this->clearLegacyUpdateMarkers();
        return 'completed';
    }

    private function applyLegacyFinishingTasks(): void
    {
        $defaults = [
            'JOIN_BETA' => 'false',
            'SKIP_UPDATE_BACKUP' => 'false',
            'CUSTOM_META_TAGS' => 'false',
            'MAINTENANCE_MODE' => 'false',
            'ALLOW_CUSTOM_CODE_IN_THEMES' => 'true',
            'ENABLE_THEME_UPDATER' => 'true',
            'ENABLE_SOCIAL_LOGIN' => 'false',
            'USE_THEME_PREVIEW_IFRAME' => 'true',
            'FORCE_ROUTE_HTTPS' => 'false',
            'HIDE_VERIFICATION_CHECKMARK' => 'false',
            'ALLOW_CUSTOM_BACKGROUNDS' => 'true',
            'ALLOW_USER_IMPORT' => 'true',
            'ALLOW_USER_EXPORT' => 'true',
            'SUPPORTED_DOMAINS' => '',
            'MANUAL_USER_VERIFICATION' => 'false',
            'DISPLAY_CREDIT_FOOTER' => 'true',
            'LOCALE' => 'en',
            'ENABLE_REPORT_ICON' => 'false',
            'ENABLE_ADMIN_BAR' => 'true',
            'ENABLE_ADMIN_BAR_USERS' => 'false',
            'SPA_MODE' => 'false',
            'DISPLAY_FOOTER_HOME' => 'true',
            'DISPLAY_FOOTER_TERMS' => 'true',
            'DISPLAY_FOOTER_PRIVACY' => 'true',
            'DISPLAY_FOOTER_CONTACT' => 'true',
            'TITLE_FOOTER_HOME' => 'Home',
            'TITLE_FOOTER_TERMS' => 'Terms',
            'TITLE_FOOTER_PRIVACY' => 'Privacy',
            'TITLE_FOOTER_CONTACT' => 'Contact',
            'HOME_FOOTER_LINK' => '',
            'FORCE_HTTPS' => 'false',
        ];
        foreach ($defaults as $key => $value) {
            if (!EnvEditor::keyExists($key)) {
                $this->addEnvironmentKey($key, $value);
            }
        }

        if (EnvEditor::keyExists('ALLOW_REGISTRATION') === false && Schema::hasColumn('pages', 'register')) {
            $register = DB::table('pages')->value('register');
            $this->addEnvironmentKey('ALLOW_REGISTRATION', $register ? 'true' : 'false');
            DB::table('pages')->update(['register' => null]);
        }

        if (EnvEditor::keyExists('ADMIN_EMAIL') && trim((string) EnvEditor::getKey('ADMIN_EMAIL')) === '') {
            $adminEmail = DB::table('users')->where('id', 1)->value('email');
            if ($adminEmail) {
                $this->editEnvironmentKey('ADMIN_EMAIL', $adminEmail);
            }
        } elseif (!EnvEditor::keyExists('ADMIN_EMAIL')) {
            $this->addEnvironmentKey('ADMIN_EMAIL', DB::table('users')->where('id', 1)->value('email') ?? '');
        }

        if (in_array(env('APP_NAME'), ['LittleLink Custom', 'LittleLink'], true)) {
            if (EnvEditor::keyExists('APP_NAME')) {
                $this->editEnvironmentKey('APP_NAME', 'LinkStack');
            } else {
                $this->addEnvironmentKey('APP_NAME', 'LinkStack');
            }
        }

        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'auth_as')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedInteger('auth_as')->nullable();
            });
        }

        if (file_exists(base_path('storage/RSTAC'))) {
            if (!copy(base_path('storage/templates/advanced-config.php'), base_path('config/advanced-config.php'))) {
                throw new RuntimeException('Could not update the advanced configuration file.');
            }
            unlink(base_path('storage/RSTAC'));
        }

        $vendorLangPath = resource_path('lang/vendor');
        if (File::exists($vendorLangPath) && !File::deleteDirectory($vendorLangPath)) {
            throw new RuntimeException('Could not clear old vendor language files.');
        }

        $this->updateLegacyPageContent();
        $this->ensureLinkTypes();
        $this->moveLegacyAssets();
        $this->renameLegacyProfileImages();
        $this->renameTwitterLinks();
        $this->normalizeThemeDirectory();
        if (EnvEditor::keyExists('MAINTENANCE_MODE')) {
            $this->editEnvironmentKey('MAINTENANCE_MODE', 'false');
        }

    }

    private function rebuildButtonCatalog(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            DB::table('migrations')
                ->where('migration', '2021_03_17_044922_create_buttons_table')
                ->delete();
            Schema::dropIfExists('buttons');
            app('migrator')->run(database_path('migrations'));
            if (!Schema::hasTable('buttons')) {
                throw new RuntimeException('The button catalog migration did not recreate its table.');
            }
            app(ButtonSeeder::class)->run();
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function updateLegacyPageContent(): void
    {
        $page = Page::first();
        if (!$page) {
            return;
        }

        $contact = (string) $page->contact;
        if (str_contains($contact, 'info@littlelink-custom.com') || str_contains($contact, 'LittleLink Custom')) {
            $page->contact = '<p><strong><a href="https://linkstack.org/">LinkStack</a></strong> is a free, open source&nbsp;link&nbsp;sharing platform. We depend on community feedback to steadily improve this project.</p><p><strong>Feel free to send us your feedback!</strong></p><ul><li>Join our <a href="https://discord.linkstack.org/">community Discord</a></li><li>Join the <a href="https://github.com/linkstackorg/linkstack/discussions">discussion forum</a></li><li>Request a feature and add it to the <a href="https://github.com/linkstackorg/linkstack/discussions/49">to-do list</a></li><li>Write us an <a href="mailto:info@linkstack.org?subject=Inquiry%20about%20LinkStack">email</a></li></ul><p>If you&#39;re having any trouble or encountered a bug, feel free to <a href="https://github.com/linkstackorg/linkstack/issues">open an issue on GitHub</a>.</p><p>&nbsp;</p>';
            $page->save();
        }

        if (str_contains((string) $page->home_message, 'LittleLink Custom')) {
            $page->home_message = '<p>Take control of your online presence with&nbsp;<a href="https://linkstack.org/"><strong>LinkStack</strong></a> the privacy-focused, open-source <strong>link management platform</strong>. Create a customizable profile page to manage <strong>all your important links in one convenient location</strong> and give your audience a seamless browsing experience.</p>';
            $page->save();
        }
    }

    private function ensureLinkTypes(): void
    {
        if (!Schema::hasTable('link_types')) {
            return;
        }

        $records = [
            ['typename' => 'text', 'title' => 'Text', 'icon' => 'bi bi-fonts', 'description' => 'Add static text to your page that is not clickable.', 'params' => '[{"tag":"textarea","id":"static-text","for":"static_text","label":"Text","name":"static_text","class":"form-control"}]'],
            ['typename' => 'email', 'title' => 'E-Mail address', 'icon' => 'bi bi-envelope-fill', 'description' => 'Add an email that opens a system dialog to compose a new email.'],
            ['typename' => 'telephone', 'title' => 'Telephone number', 'icon' => 'bi bi-telephone-fill', 'description' => 'Add a telephone number that opens a system dialog to initiate a phone call.'],
            ['typename' => 'vcard', 'title' => 'Vcard', 'icon' => 'bi bi-person-square', 'description' => 'Create or upload an electronic business card.'],
        ];

        foreach ($records as $record) {
            DB::table('link_types')->updateOrInsert(['typename' => $record['typename']], $record);
        }
    }

    private function moveLegacyAssets(): void
    {
        $moves = [
            ['img', 'assets/img'],
            ['img/background-img', 'assets/img/background-img'],
            ['littlelink/images', 'assets/linkstack/images'],
            ['studio/favicon/icons', 'assets/favicon/icons'],
        ];

        foreach ($moves as [$source, $destination]) {
            $sourcePath = base_path($source);
            $destinationPath = base_path($destination);
            if (!is_dir($sourcePath)) {
                continue;
            }
            File::ensureDirectoryExists($destinationPath);

            foreach (File::files($sourcePath) as $file) {
                $target = $destinationPath . DIRECTORY_SEPARATOR . $file->getFilename();
                if (!File::exists($target) && !File::move($file->getPathname(), $target)) {
                    throw new RuntimeException('Could not move legacy asset: ' . $file->getFilename());
                }
            }
        }
    }

    private function renameLegacyProfileImages(): void
    {
        if (!Schema::hasColumn('users', 'littlelink_name')) {
            return;
        }

        DB::table('users')->select(['id', 'littlelink_name'])->orderBy('id')->chunk(200, function ($users) {
            foreach ($users as $user) {
                if (!$user->littlelink_name) {
                    continue;
                }
                $oldPath = base_path('assets/img/' . $user->littlelink_name . '.png');
                $newPath = base_path('assets/img/' . $user->id . '.png');
                if (File::exists($oldPath) && !File::exists($newPath) && !File::move($oldPath, $newPath)) {
                    throw new RuntimeException('Could not migrate a legacy profile image.');
                }
            }
        });
    }

    private function renameTwitterLinks(): void
    {
        if (!Schema::hasTable('links') || !Schema::hasColumn('links', 'button_id')) {
            return;
        }

        $links = Link::where('button_id', 94)->orderBy('id')->get()->groupBy('user_id');
        foreach ($links as $userLinks) {
            $hasXTwitter = $userLinks->contains('title', 'x-twitter');
            foreach ($userLinks as $link) {
                if ($link->title !== 'twitter') {
                    continue;
                }
                if ($hasXTwitter) {
                    $link->delete();
                } else {
                    $link->title = 'x-twitter';
                    $link->save();
                    $hasXTwitter = true;
                }
            }
        }
    }

    private function normalizeThemeDirectory(): void
    {
        $themesPath = base_path('themes');
        if (!is_dir($themesPath)) {
            return;
        }

        foreach (File::directories($themesPath) as $directory) {
            $name = basename($directory);
            $normalized = preg_replace('/[0-9.-]/', '', $name);
            if ($normalized === '' || $normalized === $name) {
                continue;
            }
            $destination = $themesPath . DIRECTORY_SEPARATOR . $normalized;
            if (!File::copyDirectory($directory, $destination) || !File::deleteDirectory($directory)) {
                throw new RuntimeException('Could not normalize theme directory: ' . $name);
            }
        }
    }

    private function completeStage(UpdaterRun $run, string $nextStage, string $token): void
    {
        $complete = $nextStage === 'completed';
        $this->writeEnvironmentState($complete ? 'completed' : $this->environmentStage($nextStage));
        $updates = [
            'stage' => $nextStage,
            'progress' => self::STAGES[$nextStage] ?? $run->progress,
            'message' => $complete ? 'The update completed successfully.' : $this->stageMessage($nextStage),
            'completed_stages' => array_values(array_unique(array_merge($run->completed_stages ?? [], [$run->stage]))),
            'worker_token' => null,
            'worker_expires_at' => null,
        ];
        if ($complete) {
            $updates += [
                'status' => 'completed',
                'active_key' => 'completed-' . $run->id,
                'finished_at' => now(),
                'installed_version' => app(VersionService::class)->installed(),
            ];
        }

        $updated = UpdaterRun::whereKey($run->id)->where('worker_token', $token)->update($updates);
        if ($updated !== 1) {
            throw new RuntimeException('The updater worker lost ownership of the current task.');
        }
        if ($complete) {
            $completedRun = $run->fresh();
            if ($completedRun) {
                app(UpdaterNotificationService::class)->completed($completedRun);
            }
        }
    }

    private function fail(UpdaterRun $run, Throwable $exception, ?string $token = null): void
    {
        report($exception);
        $query = UpdaterRun::whereKey($run->id);
        if ($token !== null) {
            $query->where('worker_token', $token);
        }
        $updated = $query->update([
            'status' => 'failed',
            'failed_stage' => $run->stage === 'failed' ? $run->failed_stage : $run->stage,
            'stage' => 'failed',
            'message' => 'The update stopped and requires operator recovery.',
            'error' => $exception->getMessage(),
            'worker_token' => null,
            'worker_expires_at' => null,
        ]);
        if ($updated === 1) {
            $failedRun = $run->fresh();
            if ($failedRun) {
                app(UpdaterNotificationService::class)->failed($failedRun);
            }
            $this->writeEnvironmentState('failed');
        }
    }

    private function stageMessage(string $stage): string
    {
        return match ($stage) {
            'preparing' => 'Preparing database and files for the update.',
            'downloading' => 'Downloading the update package.',
            'extracting' => 'Installing the update package.',
            'migrating' => 'Applying database migrations.',
            'finishing' => 'Finishing update tasks.',
            default => 'The update is waiting for its next step.',
        };
    }

    private function environmentStage(string $stage): string
    {
        return match ($stage) {
            'downloading', 'extracting' => 'updating',
            'migrating', 'finishing' => 'finishing',
            default => 'preparing',
        };
    }

    private function ensurePersistence(): void
    {
        if (Schema::hasTable('updater_runs')) {
            return;
        }

        if (!file_exists(database_path('migrations/2026_12_02_000000_create_updater_runs_table.php'))) {
            throw new RuntimeException('The updater database migration is missing.');
        }

        $migration = require database_path('migrations/2026_12_02_000000_create_updater_runs_table.php');
        $migration->up();

        if (!Schema::hasTable(config('database.migrations'))) {
            $exitCode = Artisan::call('migrate:install');
            if ($exitCode !== 0) {
                throw new RuntimeException(Artisan::output() ?: 'Could not initialize the migration repository.');
            }
        }

        $migrationName = '2026_12_02_000000_create_updater_runs_table';
        if (
            Schema::hasTable(config('database.migrations'))
            && !DB::table(config('database.migrations'))->where('migration', $migrationName)->exists()
        ) {
            DB::table(config('database.migrations'))->insert([
                'migration' => $migrationName,
                'batch' => ((int) DB::table(config('database.migrations'))->max('batch')) + 1,
            ]);
        }
    }

    private function importLegacyHandoff(): void
    {
        if (!file_exists(base_path('backups/CANUPDATE')) || UpdaterRun::where('active_key', self::ACTIVE_KEY)->exists()) {
            return;
        }

        $installed = app(VersionService::class)->installed();
        try {
            UpdaterRun::create([
                'id' => (string) Str::uuid(),
                'target_version' => $installed,
                'installed_version' => $installed,
                'channel' => 'stable',
                'status' => 'running',
                'stage' => 'finishing',
                'progress' => self::STAGES['finishing'],
                'message' => 'Resuming finalization from a legacy updater handoff.',
                'active_key' => self::ACTIVE_KEY,
                'started_at' => now(),
            ]);
        } catch (QueryException $exception) {
            if (!UpdaterRun::where('active_key', self::ACTIVE_KEY)->exists()) {
                throw $exception;
            }
        }

        $this->writeEnvironmentState('finishing');
    }

    private function reconcileEnvironmentState(): void
    {
        $run = UpdaterRun::where('active_key', self::ACTIVE_KEY)->first();
        if (!$run) {
            return;
        }

        if (!EnvEditor::keyExists('UPDATER_WORKER_STATE')) {
            $this->resumeFailedRun($run);
            return;
        }

        $state = strtolower(trim((string) EnvEditor::getKey('UPDATER_WORKER_STATE')));
        if (in_array($state, ['retry', 'force', 'ignore errors force overwrite', 'ignore_errors_force_overwrite'], true)) {
            $this->resumeFailedRun($run);
        }
    }

    private function resumeFailedRun(UpdaterRun $run): void
    {
        if ($run->status !== 'failed' || !$run->failed_stage) {
            $this->writeEnvironmentState($this->environmentStage($run->stage));
            return;
        }

        $stage = $run->failed_stage;
        $run->update([
            'status' => 'running',
            'stage' => $stage,
            'failed_stage' => null,
            'error' => null,
            'message' => 'Retrying the failed update step: ' . $stage,
            'worker_token' => null,
            'worker_expires_at' => null,
            'finished_at' => null,
        ]);
        $this->writeEnvironmentState($this->environmentStage($stage));
    }

    private function writeEnvironmentState(string $state): void
    {
        if (EnvEditor::keyExists('UPDATER_WORKER_STATE')) {
            $this->editEnvironmentKey('UPDATER_WORKER_STATE', $state);
        } else {
            $this->addEnvironmentKey('UPDATER_WORKER_STATE', $state);
        }

        app(UpdaterNudgeGate::class)->setActive(
            in_array($state, ['preparing', 'updating', 'finishing'], true),
        );
    }

    private function clearLegacyUpdateMarkers(): void
    {
        if (EnvEditor::keyExists('UPDATE_SECURITY_KEY')) {
            $this->deleteEnvironmentKey('UPDATE_SECURITY_KEY');
        }

        $canUpdateFile = base_path('backups/CANUPDATE');
        if (file_exists($canUpdateFile) && !unlink($canUpdateFile)) {
            throw new RuntimeException('Could not remove the legacy updater handoff marker.');
        }
    }

    private function addEnvironmentKey(string $key, string $value): void
    {
        if (!EnvEditor::addKey($key, $value)) {
            throw new RuntimeException('Could not add ' . $key . ' to .env.');
        }
    }

    private function editEnvironmentKey(string $key, string $value): void
    {
        if (!EnvEditor::editKey($key, $value)) {
            throw new RuntimeException('Could not update ' . $key . ' in .env.');
        }
    }

    private function deleteEnvironmentKey(string $key): void
    {
        if (!EnvEditor::deleteKey($key)) {
            throw new RuntimeException('Could not remove ' . $key . ' from .env.');
        }
    }
}
