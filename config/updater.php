<?php

return [
    'automatic' => env('AUTO_UPDATE_ENABLED', true),
    'telemetry_enabled' => env('LINKSTACK_TELEMETRY_ENABLED', false),
    'telemetry_revision' => env('LINKSTACK_TELEMETRY_REVISION', ''),
    'beta_channel' => env('JOIN_BETA', false),
    'registration_enabled' => env('ALLOW_REGISTRATION', false),
    'admin_email' => env('ADMIN_EMAIL', ''),
    'telemetry_server' => env('LINKSTACK_TELEMETRY_SERVER', 'https://linkstack.org/api/v1/instances'),
    'trusted_ips_url' => env('UPDATER_TRUSTED_IPS_URL', 'https://raw.githubusercontent.com/LinkStackOrg/trusted-hosts/refs/heads/main/hosts.htm'),
    'trusted_ips_fallback_url' => env('UPDATER_TRUSTED_IPS_FALLBACK_URL', 'https://linkstackorg.github.io/trusted-hosts/hosts.htm'),
    'callback_secret' => env('UPDATER_CALLBACK_SECRET'),
];
