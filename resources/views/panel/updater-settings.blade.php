@extends('layouts.sidebar')

@section('content')
<div class="container-fluid content-inner mt-n5 py-0">
    <div class="row">
        <div class="col-lg-12">
            <div class="card rounded">
                <div class="card-body">
                    <h1>Updater and privacy settings</h1>
                    @if (session('status'))
                        <div class="alert alert-success">{{ session('status') }}</div>
                    @endif
                    @if (session('warning'))
                        <div class="alert alert-warning">{{ session('warning') }}</div>
                    @endif
                    <form method="POST" action="{{ route('updater.settings.update') }}">
                        @csrf
                        <input type="hidden" name="automatic_updates" value="0">
                        <div class="form-check form-switch mb-4">
                            <input class="form-check-input" type="checkbox" role="switch" id="automatic_updates" name="automatic_updates" value="1" @checked(filter_var(config('updater.automatic'), FILTER_VALIDATE_BOOLEAN))>
                            <label class="form-check-label" for="automatic_updates">Enable automatic update checks (enabled by default)</label>
                            <p class="text-muted">When a newer release is found, the regular updater may proceed without another per-release confirmation. The updater still depends on this web application being available.</p>
                        </div>
                        <input type="hidden" name="telemetry_enabled" value="0">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="telemetry_enabled" name="telemetry_enabled" value="1" @checked(filter_var(config('updater.telemetry_enabled'), FILTER_VALIDATE_BOOLEAN) && config('updater.telemetry_revision') === \App\Services\LinkStackTelemetry::DISCLOSURE_REVISION)>
                            <label class="form-check-label" for="telemetry_enabled">Opt in to LinkStack telemetry and trusted update nudges</label>
                        </div>
                        <p>Telemetry is separate from automatic updates. It sends only the fields in the locally bundled <a href="{{ route('privacy.disclosure') }}" target="_blank" rel="noopener">privacy and telemetry details</a>. It includes your domain, LinkStack/PHP versions, enabled PHP extension names, user count, and three documented non-secret settings. It does not include names, email addresses, credentials, raw configuration files, or user records. Your domain can identify your instance. Data is not sold or shared and registry entries expire after 60 days without a successful check-in. Turning this off immediately stops further responses and returns HTTP 410 to the registry so it can remove the entry; expiry is the offline fallback.</p>
                        <p>When both options are enabled, a trusted service may send a small authenticated request that triggers the regular updater. It supplies no code or package URL. The request domain must publish a <code>trusted-hosts:</code> DNS TXT entry for the caller IP; the caller must also appear in the freshly fetched external allowlist. If either check fails, the request is rejected. Local admin updates remain available.</p>
                        <button class="btn btn-primary" type="submit">Save settings</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
