<?php

return [

    /*
    |--------------------------------------------------------------------------
    | LDAP authentication
    |--------------------------------------------------------------------------
    |
    | Optional directory login. When enabled, credentials that do not match a
    | local account are checked against the LDAP server. The lookup is done with
    | an anonymous bind; the user's own password is verified by binding as the
    | DN that the search returned, so no service account credentials are stored.
    |
    | Requires the PHP ldap extension (ext-ldap) to be installed.
    |
    */

    'enabled' => env('LDAP_ENABLED', false),

    'host' => env('LDAP_HOST', 'localhost'),

    // 636 means LDAPS. With any other port the connection is plain LDAP.
    'port' => (int) env('LDAP_PORT', 636),

    'base_dn' => env('LDAP_BASE_DN', ''),

    // Verify the server certificate for LDAPS. Turn off only for self-signed
    // certificates you cannot otherwise trust.
    'tls_verify' => env('LDAP_TLS_VERIFY', true),

    // Optional CA bundle path used when verifying the server certificate.
    'ca_cert' => env('LDAP_CA_CERT'),

    'timeout' => (int) env('LDAP_TIMEOUT', 5),

    // Create a local account for an LDAP identity on its first successful login.
    'auto_provision' => env('LDAP_AUTO_PROVISION', true),

];
