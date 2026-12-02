# Contributing to LinkStack

We love your input! We want to make contributing to this project as easy and transparent as possible, whether it's:

- Reporting a bug
- Discussing the current state of the code
- Submitting a fix
- Proposing new features
- Becoming a maintainer

## We use Discord to communicate

This is the fastest way to reach us. Feel free to contact the team for any questions you have.
[Join here]( https://discord.gg/CFZm2qeCVM )

## We Develop with Github

We use github to host code, to track issues and feature requests, as well as accept pull requests.

## We Use [Github Flow](https://guides.github.com/introduction/flow/index.html), So All Code Changes Happen Through Pull Requests

Pull requests are the best way to propose changes to the codebase (we use [Github Flow](https://guides.github.com/introduction/flow/index.html)). We actively welcome your pull requests:

1. Fork the repo and create your feature branch from `beta`.
2. Clone your repository to your local machine.
3. Open a terminal window in that folder.
4. Run these commands:
```
composer update -vvv

php artisan migrate
php artisan db:seed 
php artisan db:seed --class="AdminSeeder"
php artisan db:seed --class="PageSeeder"
php artisan db:seed --class="ButtonSeeder"
```
5. Move the folder into a local web server (make sure you double-check the [requirements](https://linkstack.org/docs/d/installation-requirements/)).
6. Now edit any files you want to change.
7. Commit your changes to your forked repository.
8. Issue that pull request!

Please open pull requests against the `beta` branch, not `main`.

<details>
<summary>Updater maintainer reference</summary>

## Updater maintainer reference

This section is an implementation map for maintaining the updater. It describes the current code paths and known behavior, including gaps; it is not a rollback or disaster-recovery guide.

Technology at a glance: Laravel routes/controllers/services and Blade templates; browser-side JavaScript `fetch()` for polling and worker requests; Laravel HTTP client for remote endpoints; Eloquent/schema builder for persisted run state; Artisan for migrations, backups, and the optional CLI driver; PHP `ZipArchive` for package extraction; and `.env` edits through `EnvEditor`. There is no Laravel queue driver in the browser path.

### Request and execution trace

Starting an update and viewing its status require an authenticated admin session; the later worker nudge does not. State and work are split across HTTP requests:

1. `/update` renders the page.
2. The page requests version information and status.
3. If an update is started, `UpdaterRunService::start()` records a run, synchronously refreshes the updater Blade view, and advances the run to `backup`.
4. The browser repeatedly GETs status and POSTs one worker request. A successful worker request performs one stage and stores the next stage. The browser waits 1.2 seconds between worker calls; when idle it polls every 5 seconds.
5. The updater layout, maintenance page, and sidebar load `components/updater-worker-nudge.blade.php`. On page load/navigation it sends a fire-and-forget POST to `/update/nudge`, with no admin session, session middleware, or CSRF token. The endpoint only advances an already-active run (or imports a legacy `CANUPDATE` handoff); it cannot choose a target or start a new update.
6. If the updater tab closes, later page views from the maintenance page or authenticated sidebar can continue advancing the run. The browser request is the trigger: work is not advanced just because the server receives an arbitrary API/static request. `php artisan linkstack:update` is an optional driver for the same service; there is no global queue daemon.
7. Admin dashboard requests run a cached auto-update check at most once every six hours when `AUTO_UPDATE_ENABLED=true`. It creates a durable run for a newer release; it does not put update discovery on arbitrary or anonymous page requests.
8. An opted-in installation exposes telemetry only after two source-IP checks. Before Laravel boots, `index.php` rate-limits requests and checks the requested domain's DNS TXT record for `trusted-hosts:<caller-ip>`. Laravel rate-limits again, fetches the trusted-IP document fresh, and checks the same caller IP before returning telemetry or accepting a callback. Remote callbacks additionally require a shared-secret HMAC, timestamp, nonce, both opt-ins, and an eligible update check before advancing at most one stage.

| Route | Method | Controller method | Purpose |
| --- | --- | --- | --- |
| `/update` | GET | `UpdaterController::index()` | Renders the browser UI. |
| `/update/versions` | GET | `UpdaterController::versions()` | Returns installed/latest versions and availability. |
| `/update/status` | GET | `UpdaterController::status()` | Reads the active run; also reconciles updater state and legacy handoff markers. |
| `/update/start` | POST | `UpdaterController::start()` | Starts a run and synchronously refreshes the updater page. |
| `/update/work` | POST | `UpdaterController::work()` | Claims and performs at most one stage. |
| `/update/nudge` | POST | `UpdaterController::nudge()` | Public, sessionless, CSRF-exempt fire-and-forget trigger; advances one step only if a run is already active. |
| `/update/auto-check` | POST | `UpdaterController::checkAutomatically()` | Authenticated admin trigger for a throttled version check and durable automatic run creation. |
| `/update/auto-trigger` | POST | `TelemetryController::trigger()` | Sessionless central callback; live allowlist lookup, HMAC/timestamp/nonce validation, opt-in gates, then one bounded updater step. |
| `/telemetry/v1` | GET | `TelemetryController::telemetry()` | Returns the exact local v1 payload only after opt-in and a fresh trusted-IP-list match; requires a challenge query value. |
| `/privacy.yml` | GET | `TelemetryController::disclosure()` | Serves the unnumbered, root-level telemetry/privacy disclosure. |
| `/telemetry/disclosure/v1` | GET | `TelemetryController::disclosure()` | Compatibility alias for `/privacy.yml`. |
| `/license` | GET | `TelemetryController::license()` | Serves bundled GNU Affero GPL license text with fixed LinkStack attribution; not editable from admin configuration. |
| `/admin/updater-settings` | GET/POST | `UpdaterSettingsController` | Admin controls for automatic updates and independent telemetry consent. |

The page, versions, status, start, and response-bearing `/update/work` routes are nested in the `auth` and `admin` middleware groups in [`routes/web.php`](./routes/web.php). Starting still requires an authenticated admin and Laravel CSRF protection. `/update/nudge` is deliberately outside those groups and excludes session startup, session error sharing, and CSRF middleware. It returns no run details. A worker request is a separate PHP request, not an asynchronous PHP process.

### Source map

| File | Trace point |
| --- | --- |
| [`routes/web.php`](./routes/web.php) | Route definitions and auth middleware. |
| [`app/Http/Controllers/UpdaterController.php`](./app/Http/Controllers/UpdaterController.php) | Maps HTTP requests to service calls and formats JSON run data. Version checks return HTTP 503 on errors; start errors return 422. |
| [`app/Http/Controllers/TelemetryController.php`](./app/Http/Controllers/TelemetryController.php) | Serves fixed GNU Affero GPL license/disclosure, privacy-gated telemetry payload, and allowlisted HMAC callback. |
| [`index.php`](./index.php) | Before Laravel boots, globally rate-limits the sensitive callback/telemetry paths and rejects callers absent from the requested domain's DNS TXT trusted-hosts record. The rate-limit file contains no client IP. |
| [`resources/views/update.blade.php`](./resources/views/update.blade.php) | Browser polling, start request, sequential worker requests, progress labels, and transient-error retry behavior. |
| [`resources/views/components/updater-worker-nudge.blade.php`](./resources/views/components/updater-worker-nudge.blade.php) | Fire-and-forget public worker request included only in updater, maintenance, and sidebar views. |
| [`app/Services/UpdaterNudgeGate.php`](./app/Services/UpdaterNudgeGate.php) | Global nudge rate limiter and low-cost active-run hint; prefers Redis, falls back to `.env` and a host-local lock file. |
| [`resources/views/layouts/sidebar.blade.php`](./resources/views/layouts/sidebar.blade.php) | Admin update indicator; it independently fetches the stable or beta version endpoint. |
| [`app/Services/UpdaterRunService.php`](./app/Services/UpdaterRunService.php) | Run lifecycle, worker lease, stage dispatch, file/database changes, failure recording, and `.env` state. This is the main implementation file. |
| [`app/Services/UpdaterSelfUpdater.php`](./app/Services/UpdaterSelfUpdater.php) | Fetches and validates the remote updater Blade source, writes a temporary file, and renames it over `resources/views/update.blade.php`. |
| [`app/Services/VersionService.php`](./app/Services/VersionService.php) | Reads local version and fetches remote version strings. |
| [`config/updater.php`](./config/updater.php) | Auto-update default, telemetry consent/revision, trusted allowlist source URL, and callback secret configuration. |
| [`app/Services/TrustedUpdaterIpAllowlist.php`](./app/Services/TrustedUpdaterIpAllowlist.php) | Fetches and validates the external IP list on every remote data/callback request; no cached or local IP authorization fallback. |
| [`app/Services/LinkStackTelemetry.php`](./app/Services/LinkStackTelemetry.php) | Defines the exact versioned telemetry response and allowlisted setting values. |
| [`app/Services/TelemetryRegistrationService.php`](./app/Services/TelemetryRegistrationService.php) | Registers an opted-in domain with the external registry, stores its one-time challenge and returned callback secret, and requests deletion on opt-out. |
| [`app/Services/UpdaterCache.php`](./app/Services/UpdaterCache.php) | Provides persistent cache state for throttles, challenges, and callback replay protection; maps the `array` test driver to the file store. |
| [`privacy.yml`](./privacy.yml) | Root-level static telemetry/privacy disclosure. The payload-consent revision is maintained in code, not in the document name. |
| [`app/Services/UpdaterNotificationService.php`](./app/Services/UpdaterNotificationService.php) | Sends SMTP email to `ADMIN_EMAIL` for automatic update starts, completed updates, and failures when SMTP is configured. |
| [`resources/views/panel/updater-settings.blade.php`](./resources/views/panel/updater-settings.blade.php) | Admin toggles and privacy/automatic-update explanation. |
| [`app/Models/UpdaterRun.php`](./app/Models/UpdaterRun.php) | Eloquent representation and casts for persisted run state. |
| [`database/migrations/2026_12_02_000000_create_updater_runs_table.php`](./database/migrations/2026_12_02_000000_create_updater_runs_table.php) | Run, stage, error, lease, and completion fields. The service can create this table directly if it is missing. |
| [`app/Console/Commands/RunUpdater.php`](./app/Console/Commands/RunUpdater.php) | Optional Artisan wrapper calling the same runner. |
| [`resources/views/components/pre-update.blade.php`](./resources/views/components/pre-update.blade.php) and [`resources/views/components/finishing.blade.php`](./resources/views/components/finishing.blade.php) | Legacy updater code. Preserve for old updater clients; new runs use backend logic in `UpdaterRunService`. |
| [`version.yml`](./version.yml), [`vbeta.yml`](./vbeta.yml), [`version.json`](./version.json), and `vbeta.json` | Current scalar version files and retained legacy files. |
| [`.github/workflows/release.yml`](./.github/workflows/release.yml) | Builds release archives and updates repository version files. |

### Stage order and adding a step

Current normal run order:

`self_update` (synchronous in `start`) → `backup` → `preparing` → `downloading` → `extracting` → `migrating` → `finishing` → `completed`

`UpdaterRunService::performStage()` dispatches stage names. Each stage method returns the next stage. The `STAGES` constant stores progress values; `stageMessage()` and `environmentStage()` drive operator text and `UPDATER_WORKER_STATE`. The visible checkpoint list is separately maintained in the `stages` array in `resources/views/update.blade.php`.

When adding a stage, update all of these together:

1. Add its progress value to `STAGES`.
2. Add dispatch in `performStage()` and implement a method returning the next stage.
3. Add a message in `stageMessage()` and map it in `environmentStage()`.
4. Add a browser checkpoint label to `update.blade.php`.
5. Add or update tests for transition, failure, and retry behavior.

One worker call marks a stage complete only after its method returns. If a method performs partial side effects and then throws, retry re-enters that stage. Make steps idempotent or explicitly detect their own completed effects. Prefer Laravel migrations for schema changes so migration history remains authoritative. Progress and browser labels are not automatic from the stage dispatch.

### Pre-update, post-update, and version-gated behavior

- `start()` runs before the first worker step. It creates a `self_update` run and synchronously calls `UpdaterSelfUpdater::refresh()`. A refresh error fails the run; it does not silently continue with an unknown page.
- `prepareLegacySchema()` is the current pre-download preparation hook. It gates compatibility changes on the run's captured `installed_version` using `version_compare()` (currently thresholds include `4.0.0` and `4.8.1`). Put new pre-update work here or create an explicit stage if the work needs its own progress, timeout, or retry boundary.
- `finish()` runs after archive extraction and migrations. It invokes `applyLegacyFinishingTasks()`, rebuilds the button catalog, clears compiled views, and clears legacy handoff markers.
- `UpdaterRun` stores `installed_version`, `target_version`, and `completed_stages`. For prior-version behavior, compare `installed_version` with a threshold; for intended release behavior, compare `target_version`. Do not infer the original version from `version.yml` after extraction because the update archive may already have replaced it.
- The run table keeps completed and failed history. Use `completed_stages` for which stages succeeded in the active run. A stage that throws is not marked complete and may execute again.
- The old `pre-update.blade.php` checks PHP >= 8.2 and legacy version thresholds, but the current backend does not call that component as its pre-update hook.

### PHP compatibility gate: current gap

There is currently no PHP-version gate in `UpdaterRunService::start()` or `versions()`. The PHP 8.2 check in `pre-update.blade.php` belongs to the legacy flow and does not protect a current backend run. To block an incompatible update, add a server-side check before creating/refreshing a run in `start()` (and report the reason in the start response). Do not rely only on hiding the frontend button. If different releases have different PHP requirements, the updater needs reliable target-release compatibility metadata; a single current-version constant will not express that safely.

#### Field note for the next maintainer

The synchronous self-update is a useful early-warning point: it replaces the updater Blade page from the configured pre-update host before the package stages begin. That refreshed page can be used to add a compatibility check or display an update warning before the browser starts asking for worker steps. For example, it could check PHP version or required extensions that the current application did not need but the target release does. It could also display an in-app advisory for a breaking issue or vulnerability.

Treat that refreshed page as the user-facing tripwire, not the lock on the door. A browser-side check can prevent the normal UI flow, but it does not prevent someone from calling the authenticated start/worker endpoints directly. For a real update veto, enforce the same condition in `UpdaterRunService::start()` (before creating a run or refreshing the view), and optionally return the reason from `versions()` so the page can explain the block. For release-specific requirements, publish trustworthy target-version metadata; do not guess requirements from the installed version or hardcode a check only in JavaScript. If the check itself calls an external service, give it a short timeout and define what happens on timeout: a compatibility/security gate should fail closed, while an informational advisory should normally fail open and leave the update path usable.

Note to self: the updater is not independent of the app's normal Laravel foundation. Its routes use Laravel `auth` and `admin` middleware, and updater run state is stored in the application's database. User records are database-backed, and the configured session driver may also use the database. A broken database, migration mismatch, or authentication/session problem can therefore block both access to the updater and its ability to record or advance work. The web-only worker avoids a separate queue service; it does not make the updater database-free or bypass Laravel authentication.

### Version and archive endpoints

- [`version.yml`](./version.yml) is the local installed-version source read by `VersionService`. It is one version string, not a YAML mapping; the code reads and validates the file contents rather than using a YAML parser.
- [`vbeta.yml`](./vbeta.yml) is generated and included as beta release metadata. The current app does not read it as its installed-version source; it still reads `version.yml`.
- `version.json` and `vbeta.json` are retained in release packages for legacy clients. Keep legacy pre-update logic using the files it expects.
- `VersionService::UPDATER_REVISION` is hardcoded as `2.0`. `VersionService::endpoint()` appends `updater-rev=2.0` to stable `VERSION_SERVER` and beta `BETA_SERVER`. This revision selects the new plain-version response. If the response contract changes, update the constant, external host routing/response, tests, and this note together.
- The old version-check URL without `updater-rev` is a compatibility endpoint and returns a fixed 4.8.x version; it is not the current release source.
- `UpdaterRunService::download()` requests `UPDATE_SERVER/{target_version}.zip` for stable and `BETA_SERVER/{target_version}.zip` for beta. The filename must exactly match the version string returned by the selected version endpoint.
- [`release.yml`](./.github/workflows/release.yml) derives these version files from the pushed tag, includes them in packages, and retains legacy JSON outputs. Release server routing and archive naming are external to this repository.

### Environment overrides for update hosting

The updater reads these values with `env()`:

| Variable | Request built by the updater | Default |
| --- | --- | --- |
| `VERSION_SERVER` | Stable plain version string plus `?updater-rev=2.0` (or `&` if the base already has a query). | `https://version.linkstack.org/` |
| `BETA_SERVER` | Beta version string plus revision query, and beta `/{version}.zip` archive. | `https://beta.linkstack.org/` |
| `UPDATE_SERVER` | Stable `/{version}.zip` archive. | `https://update.linkstack.org/` |
| `PRE_UPDATE_SERVER` | Stable `/update` Blade source for updater self-refresh. | `https://pre-update.linkstack.org/` |
| `BETA_PRE_UPDATE_SERVER` | Beta `/update` Blade source for updater self-refresh. | `https://pre-update.linkstack.org/beta/` |

Custom hosts must serve the expected response/file at each constructed URL. Keep `BETA_SERVER` as a URL base: it is used both as a version endpoint base and as a ZIP base. The version endpoint's response is plain text, not JSON.

### Timeouts, retries, and queue limits

- Version requests use Laravel `Http::timeout(5)`. `versions()` currently fetches both stable and beta versions, even when only one channel is active. If either call times out or returns an error, `/update/versions` returns 503; the sidebar treats a failed fetch as unavailable, and the updater page displays a transient error and retries its poll after 5 seconds.
- Self-refresh uses a 20-second HTTP timeout. A timeout or incompatible page response fails the run before the normal update stages.
- Archive download uses a 120-second HTTP timeout. Failure records the stage as failed; it is not transparently retried as a successful download.
- Browser network/request errors retry polling after 5 seconds. Worker stage errors are instead persisted as failed runs and require operator recovery (fix the cause, then set `UPDATER_WORKER_STATE=retry` or remove the state key and reopen `/update`).
- PHP calls `set_time_limit(0)` for updater work, but web-server, proxy, PHP-FPM, and host request limits can still terminate a long worker request. Keep individual stages bounded where possible.
- A database worker lease lasts 30 minutes. It normally prevents concurrent workers from claiming the active run and permits a later request to reclaim an expired lease. It is not a job queue, heartbeat, or exactly-once guarantee. If a worker exceeds its lease, another request can claim the same stage while the original request is still running; the stale worker token prevents the old worker from committing its transition, but cannot undo side effects it already performed.
- A nudge is globally rate-limited to one accepted request every two seconds across visitors. Redis is used for both the active-run hint and rate limit when `CACHE_DRIVER=redis`; without Redis, the active hint falls back to `UPDATER_WORKER_STATE` in `.env`, and a `flock()` lock file in `storage/framework/cache/` enforces the rate limit on that host. The file fallback is not coordinated across multiple application hosts unless that path is on shared storage.
- `AUTO_UPDATE_ENABLED` defaults to true. Admin dashboard checks use a cache lock and a six-hour successful-check interval; version-service errors release the interval so the next dashboard trigger can retry. The installer and `/admin/updater-settings` expose the same setting. Manual admin update routes remain available when automatic updates are disabled.
- `LINKSTACK_TELEMETRY_ENABLED` defaults to false. Enabling it stores the accepted `LINKSTACK_TELEMETRY_REVISION`; code sends the payload only when that revision equals `LinkStackTelemetry::DISCLOSURE_REVISION`. The installer and admin settings link to the root `privacy.yml`. The disclosure itself is deliberately unnumbered; the consent revision lives in code. Changes to payload fields/purpose require an updated disclosure and code revision, plus renewed consent; do not broaden an existing revision's payload remotely.
- The v1 response contains the request host/domain, installed LinkStack version, PHP version, loaded extension names, user-row count, and exactly three settings (`AUTO_UPDATE_ENABLED`, `JOIN_BETA`, `ALLOW_REGISTRATION`). Do not add names, email, raw phpinfo, `.env`, arbitrary config, or user records. A challenge is echoed for the central enrollment verifier; the central service must issue and consume its challenge once.
- On opt-in, the app POSTs only `domain` and `disclosure_revision` to `{LINKSTACK_TELEMETRY_SERVER}/register`. The central API must fetch the one-time challenge over HTTPS from that exact domain. The local endpoint only responds when the request `Host` matches the domain bound to the challenge; this demonstrates control of the domain's web endpoint. `/license` identifies the bundled software but is not proof of domain ownership. The challenge is held locally for ten minutes and accepted once. The registry response contract is JSON containing `challenge` and a unique `callback_secret`; that secret is a per-instance HMAC credential shared by the registry and instance for authenticating remote update-trigger requests. It does not prove domain ownership and is never part of telemetry. The secret is stored locally in `.env`. `LINKSTACK_TELEMETRY_SERVER` defaults to `https://linkstack.org/api/v1/instances`.
- On opt-out, the app first persists telemetry disabled locally, then sends `DELETE {LINKSTACK_TELEMETRY_SERVER}/{domain}` with the callback secret as a bearer token. A failed deletion is surfaced in admin settings; `/telemetry/v1` returns HTTP 410 after the fresh allowlist check, and the registry's 60-day expiry remains the offline fallback.
- `/license` is served from the bundled `LICENSE` (GNU Affero GPL) file with a fixed LinkStack attribution and is not based on admin-editable content. It identifies the application but does not prove domain ownership; the challenge fetch over HTTPS from the exact domain is the ownership check.
- `UPDATER_TRUSTED_IPS_URL` defaults to `https://raw.githubusercontent.com/LinkStackOrg/trusted-hosts/refs/heads/main/hosts.htm`; `UPDATER_TRUSTED_IPS_FALLBACK_URL` defaults to `https://linkstackorg.github.io/trusted-hosts/hosts.htm`. These are newline-delimited IP/CIDR lists. Both sources are fetched live for every telemetry response or remote update callback; the first source is used unless its connection or HTTP request fails, in which case the GitHub Pages copy is fetched. Malformed or empty lists fail closed. No IP allowlist is stored in this repository or accepted from `.env`; `.env` can override the source URLs. Do not cache list contents. Remove compromised egress IPs from both copies promptly.
- At the time this documentation was updated, both published lists contained only a loopback address. Remote callbacks therefore cannot pass the external-list check until the trusted service's real egress IPs are published in both lists and in the enrolled domain's DNS TXT record.
- Before Laravel boots, `index.php` allows at most one guarded request per second across the instance, then performs a DNS TXT lookup for the incoming request's domain. A `trusted-hosts:` TXT value must contain the caller's exact IP. After Laravel boots, the controllers apply their own endpoint rate limit and fetch the GitHub allowlist fresh; the IP must pass both checks before telemetry data is sent or a callback is processed. Keep each enrolled domain's DNS TXT values aligned with the two GitHub list copies. If the DNS record or either fresh list check fails, the request is rejected; local admin updates remain available. The preboot rate-limit file contains only a timestamp, not an IP address. This deliberately coarse gate caps DNS lookups before Laravel starts.
- Remote `/update/auto-trigger` also requires `UPDATER_CALLBACK_SECRET` and HMAC-SHA256 over `timestamp + newline + nonce + newline + raw request body`, supplied as `X-LinkStack-Timestamp`, `X-LinkStack-Nonce`, and `X-LinkStack-Signature`. Timestamps are limited to five minutes and a nonce can be used once. Both auto-update and telemetry must be enabled at the current disclosure revision. Do not weaken the allowlist check or use local IP overrides as a recovery path; if remote authorization is unavailable, the authenticated local updater remains usable.
- The app exposes the LinkStack side only; no central registry service, registration database, enrollment challenge issuer, or callback-secret provisioning service is implemented in this repository. Central deployment must implement the documented 60-day lease, use a unique challenge once, fetch it over HTTPS from the exact registered domain, enroll instances, provision `UPDATER_CALLBACK_SECRET` securely, and send the signature headers. Do not announce central automatic nudges as live until both IP-list sources, domain DNS TXT records, and that service are deployed.
- Central registration contract: POST `{LINKSTACK_TELEMETRY_SERVER}/register` with JSON `{domain, disclosure_revision}`; return JSON `{challenge, callback_secret}`. The app stores the challenge with the requested domain for ten minutes and permits one matching-Host `/telemetry/v1?challenge=...` response. The central server must fetch the challenge over HTTPS from the exact domain, then consume the challenge and exact disclosure payload. Opt-out sends `DELETE {LINKSTACK_TELEMETRY_SERVER}/{domain}` with the callback secret as bearer authorization; stop collection locally before attempting deletion. Registration and deletion failures are reported to the admin, not treated as successful.
- The default `LINKSTACK_TELEMETRY_SERVER` is `https://linkstack.org/api/v1/instances`; the API is not deployed by this app change. `UPDATER_CALLBACK_SECRET` is provisioned only from the validated HTTPS registry response. Never put it in telemetry, logs, URLs, or browser-visible markup.
- Community-operated registries can be selected with `LINKSTACK_TELEMETRY_SERVER` and independently hosted live allowlist URLs in `UPDATER_TRUSTED_IPS_URL` and `UPDATER_TRUSTED_IPS_FALLBACK_URL`; the IP list itself remains external and is fetched on every remote action. Do not add callback IPs to `.env`. Changing to an alternative server also changes who receives opted-in telemetry, so explain that choice to the instance administrator.
- `UpdaterCache` uses the configured cache store, falling back from the in-memory `array` driver to file storage so one-time challenges and callback nonces survive requests. File cache is host-local; multi-node instances must use a shared store (prefer Redis) for replay prevention and auto-check throttling to be consistent across nodes.
- Configure the web server's trusted proxy list narrowly. Laravel's `Request::ip()` and PHP's `REMOTE_ADDR` are checked by separate layers; trusted proxy configuration and upstream proxy ACLs must ensure both identify the true caller rather than a spoofable forwarded header. The preboot check sees the TCP peer in `REMOTE_ADDR`; deployments behind a reverse proxy must account for that in the DNS record and network setup or the early check will reject central requests. Keep TLS certificate validation enabled for both allowlist fetches and central probes.
- `UpdaterNotificationService` sends start notices only for automatically created update runs, completion notices for completed runs, and failure notices for any failed run. It sends only when `MAIL_MAILER=smtp`, the SMTP host is configured, and `ADMIN_EMAIL` is valid. Notification exceptions are logged and do not alter update state.
- The nudge checks the active hint before touching the updater tables. If the hint is false, it returns without a database lookup. If it is true (or a legacy `backups/CANUPDATE` marker exists), the nudge request queries the database to verify/reconcile the active run, updates the Redis hint based on the real state, and advances at most one step. The browser sends this as a fire-and-forget HTTP request, so the page does not wait for the worker result.
- Nudge includes are intentionally limited to the updater layout, the maintenance page, and the admin sidebar. Do not add a global middleware or nudge to every public page/API. The maintenance page is assumed to be the visitor-facing page while an update is active.
- There is no cron requirement and no server-side global hook on arbitrary requests, APIs, or static assets. If there is no traffic to one of the included pages, work pauses until another page view or the optional Artisan command.
- If PHP or the web server kills a worker request, the process may not record a failed status. The lease can remain occupied until it expires, so recovery may require waiting for expiry before another request can claim the stage. Reverse-proxy/PHP-FPM request limits can be shorter than the HTTP client's own timeout.

### Persistence, retries, and failure model

`updater_runs` is the durable source of run history and includes active stage, previous/target version, failure details, completed stages, and worker lease. `UPDATER_WORKER_STATE` in `.env` mirrors coarse operator state (`preparing`, `updating`, `finishing`, `completed`, or `failed`). `retry`/`force` values trigger a failed-stage retry; removing the key also invokes the recovery path.

There is no full-system failsafe or atomic deployment switch. The updater extracts files in place and applies database migrations; a later failure can leave a mixture of old/new files or a migrated database. The backup command is file-only (`--only-files`), so in particular it does not back up a MySQL database. The ZIP is path-checked before extraction, but that is not rollback protection. The operational truth is blunt: if it bricks, that is a feature. Restore/recovery may require manual work outside the updater.

Once an admin has created an active run, any visitor whose browser loads the maintenance page can cause the next worker stage to run. The admin sidebar and updater page also nudge as fallbacks. This is intentional queue nudging, not update authorization: `/update/nudge` cannot start an update or select a different package, but any visitor can make an already-approved run progress. Treat code in every worker stage as publicly triggerable after the admin starts the run.

This minimal nudge loop is only wired for the updater. Any future background task/queue feature needs its own activation hint, authorization decision, idempotency/retry rules, rate limit, and browser/server trigger. Do not assume the updater nudge is a general-purpose queue worker.

Do not treat retries as rollback: a failure can occur after some effects have already happened. Keep steps repeat-safe, rely on idempotent schema checks/migrations, and make any irreversible operation explicit.

### Known maintenance hazards

- The updater revision (`2.0`) is hardcoded in `VersionService`; version thresholds (`4.0.0`, `4.8.1`) are hardcoded in `prepareLegacySchema()`. There is no central update manifest describing per-release steps or PHP requirements.
- A version endpoint outage prevents update discovery because both channels are fetched by `versions()`. Consider separating channel lookups or caching only if the behavior and stale-version policy are defined.
- Stage transitions, progress values, UI checkpoint labels, and environment-state mapping are maintained in different places. Missing one creates misleading progress or recovery state.
- Do not remove the legacy JSON files or legacy updater Blade components until old clients no longer depend on them.
- The refreshed page comes from an external host and replaces the local view. Its expected route markers are checked, but deployment synchronization and compatibility across hosts still need release coordination.
- The backup is not a database rollback, and file extraction is in place. Test upgrades against realistic copies before relying on them for production recovery.
- A release can be downloaded/extracted but still fail to run if runtime dependencies do not match the active PHP installation (for example, an SQLite extension package installed for a different PHP minor version). When diagnosing, compare the web runtime's PHP version and loaded extensions, then inspect the run's stored error and application/server logs.

</details>

### Credentials for your development environment
The default seeded user is `admin@admin.com` with password `12345678` as set in [AdminSeeder.php](database/seeders/AdminSeeder.php)

## Any contributions you make will be under the GPL-3.0 Software License

In short, when you submit code changes, your submissions are understood to be under the same [GPL-3.0](https://choosealicense.com/licenses/gpl-3.0/) that covers the project. Feel free to contact the maintainers if that's a concern.

## Report bugs using Github's [issues](https://github.com/briandk/transcriptase-atom/issues)

We use GitHub issues to track public bugs. Report a bug by [opening a new issue](); it's that easy!

## Write bug reports with detail, background, and sample code

**Great Bug Reports** tend to have:

- A quick summary and/or background
- Steps to reproduce
  - Be specific!
  - Give sample code if you can. [My stackoverflow question](http://stackoverflow.com/q/12488905/180626) includes sample code that *anyone* with a base R setup can run to reproduce what I was seeing
- What you expected would happen
- What actually happens
- Notes (possibly including why you think this might be happening, or stuff you tried that didn't work)

People *love* thorough bug reports. I'm not even kidding.


## License

By contributing, you agree that your contributions will be licensed under its GPL-3.0 License.
