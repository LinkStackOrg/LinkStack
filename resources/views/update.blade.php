@extends('layouts.updater')

@push('updater-body')
    <div class="container updater">
        <div class="logo-container fadein">
            <img id="updater-logo" class="logo-img" src="{{ asset('assets/linkstack/images/logo.svg') }}" alt="LinkStack">
        </div>
        <h1 id="updater-title">{{ __('messages.Updater') }}</h1>
        <p id="updater-message" role="status" aria-live="polite">Checking updater status...</p>

        <div id="updater-progress" class="progress" hidden>
            <div id="updater-progress-bar" class="progress-bar"></div>
        </div>
        <p id="updater-stage"></p>
        <ol id="updater-checkpoints" class="checkpoints" hidden></ol>
        <div id="updater-error" class="alert-box alert-box-error" role="alert" hidden></div>
        <div id="updater-actions" class="row" hidden>
            <button id="updater-start" type="button">{{ __('messages.Update automatically') }}</button>
            <a class="btn" href="https://linkstack.org/update" target="_blank" rel="noopener">
                <button type="button"><i class="fa-solid fa-download btn"></i> {{ __('messages.Update manually') }}</button>
            </a>
        </div>
        <div id="updater-complete" class="row" hidden>
            <a class="btn" href="{{ url('dashboard') }}">
                <button type="button"><i class="fa-solid fa-house-laptop btn"></i> {{ __('messages.Admin Panel') }}</button>
            </a>
            <a class="noteslink" href="{{ rtrim(env('REPOSITORY_URL', 'https://github.com/linkstackorg/linkstack/'), '/') }}/releases/latest" target="_blank" rel="noopener">
                {{ __('messages.View the release notes') }}
            </a>
        </div>
    </div>

    <style>
        .updater { gap: 12px; text-align: center; }
        .updater .logo-img { width: 250px; }
        .progress { width: min(520px, 85vw); height: 14px; overflow: hidden; border-radius: 8px; background: #ddd; }
        .progress-bar { height: 100%; width: 0; background: #0085ff; transition: width .3s ease; }
        .checkpoints { width: min(520px, 85vw); padding-left: 28px; text-align: left; }
        .checkpoints li { margin: 8px 0; }
        #updater-error { max-width: min(700px, 90vw); overflow-wrap: anywhere; }
        #updater-start:disabled { opacity: .7; cursor: wait; }
    </style>

    <script>
        (() => {
            const endpoints = {
                versions: @json(route('updater.versions')),
                status: @json(route('updater.status')),
                start: @json(route('updater.start')),
                work: @json(route('updater.work'))
            };
            const csrf = @json(csrf_token());
            const stages = [
                ['backup', 'Create backup'],
                ['preparing', 'Prepare existing data'],
                ['downloading', 'Download update'],
                ['extracting', 'Install update files'],
                ['migrating', 'Apply database migrations'],
                ['finishing', 'Finish update']
            ];
            const title = document.getElementById('updater-title');
            const message = document.getElementById('updater-message');
            const stageText = document.getElementById('updater-stage');
            const progress = document.getElementById('updater-progress');
            const progressBar = document.getElementById('updater-progress-bar');
            const checkpoints = document.getElementById('updater-checkpoints');
            const errorBox = document.getElementById('updater-error');
            const actions = document.getElementById('updater-actions');
            const startButton = document.getElementById('updater-start');
            const complete = document.getElementById('updater-complete');
            let workerActive = false;
            let stopped = false;
            let versions = null;

            async function request(url, method = 'GET') {
                const response = await fetch(url, {
                    method,
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Cache-Control': 'no-cache',
                        ...(method === 'POST' ? {'X-CSRF-TOKEN': csrf} : {})
                    }
                });
                if (!(response.headers.get('content-type') || '').includes('application/json')) {
                    const error = new Error('The updater session expired or the server returned an unexpected response.');
                    error.status = response.status === 200 ? 401 : response.status;
                    throw error;
                }
                const payload = await response.json();
                if (!response.ok) {
                    const error = new Error(payload.error || `Request failed (${response.status})`);
                    error.status = response.status;
                    throw error;
                }
                return payload;
            }

            function showError(text) {
                errorBox.textContent = text;
                errorBox.hidden = false;
                message.textContent = 'The updater could not continue.';
                stopped = true;
            }

            function showTransientError(text) {
                errorBox.textContent = `${text} Retrying automatically...`;
                errorBox.hidden = false;
                message.textContent = 'Waiting for the web worker to respond.';
                stopped = false;
            }

            function renderRun(run) {
                if (!run) return false;
                errorBox.hidden = true;
                actions.hidden = true;
                complete.hidden = true;
                progress.hidden = false;
                checkpoints.hidden = false;
                document.getElementById('updater-logo').src = @json(asset('assets/linkstack/images/logo-loading.svg'));
                document.getElementById('updater-logo').classList.add('loading');
                progressBar.style.width = `${Math.max(0, Math.min(100, run.progress || 0))}%`;
                message.textContent = run.message || 'Update in progress.';
                stageText.textContent = `Version ${run.targetVersion} · ${run.stage}`;

                const done = new Set(run.completedStages || []);
                checkpoints.replaceChildren();
                for (const [stage, label] of stages) {
                    const item = document.createElement('li');
                    item.textContent = `${done.has(stage) ? '✓ ' : ''}${label}`;
                    checkpoints.appendChild(item);
                }

                if (run.status === 'failed') {
                    showError(run.error || run.message || 'The update failed.');
                    return true;
                }
                if (run.status === 'completed') {
                    title.textContent = 'Success!';
                    message.textContent = run.message || 'The update completed successfully.';
                    progressBar.style.width = '100%';
                    document.getElementById('updater-logo').src = @json(asset('assets/linkstack/images/logo.svg'));
                    document.getElementById('updater-logo').classList.remove('loading');
                    complete.hidden = false;
                    stopped = true;
                    return true;
                }
                if (run.status === 'cancelled') {
                    showError(run.message || 'The update queue was cleared in .env.');
                    return true;
                }
                return true;
            }

            async function poll() {
                if (stopped || workerActive) return;
                workerActive = true;
                try {
                    const payload = await request(endpoints.status);
                    if (renderRun(payload.run)) {
                        if (!stopped) {
                            const worked = await request(endpoints.work, 'POST');
                            renderRun(worked.run);
                            if (!stopped) window.setTimeout(poll, 1200);
                        }
                    } else {
                        errorBox.hidden = true;
                        const info = versions || await request(endpoints.versions);
                        versions = info;
                        if (info.available) {
                            title.textContent = 'Update available';
                            message.textContent = `${info.installed} → ${info.target}`;
                            stageText.textContent = info.channel === 'beta' ? 'Beta channel' : 'Stable channel';
                            actions.hidden = false;
                        } else {
                            title.textContent = 'Up to date';
                            message.textContent = 'There is no new version available.';
                            stageText.textContent = `Installed version ${info.installed}`;
                        }
                        window.setTimeout(poll, 5000);
                    }
                } catch (error) {
                    if (error.status === 401 || error.status === 403) {
                        showError(error.message);
                    } else {
                        showTransientError(error.message);
                        window.setTimeout(poll, 5000);
                    }
                } finally {
                    workerActive = false;
                }
            }

            startButton.addEventListener('click', async () => {
                startButton.disabled = true;
                actions.hidden = true;
                message.textContent = 'Preparing the updater...';
                try {
                    const payload = await request(endpoints.start, 'POST');
                    renderRun(payload.run);
                    stopped = false;
                    window.setTimeout(poll, 100);
                } catch (error) {
                    showTransientError(error.message);
                    window.setTimeout(poll, 1000);
                } finally {
                    startButton.disabled = false;
                }
            });

            poll();
        })();
    </script>
@endpush
