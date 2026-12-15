<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Optional LDAP authentication.
 *
 * The directory is searched anonymously for an entry whose mail or uid matches
 * the login identifier; the password is then verified by binding as that
 * entry's DN. No service account credentials are needed or stored.
 *
 * A local account is created for a new LDAP identity (unless "auto_provision"
 * is disabled), so the rest of the application keeps working with its normal
 * User model and a passwordless local account.
 */
class LdapAuth
{
    public static function enabled(): bool
    {
        return (bool) config('ldap.enabled') && extension_loaded('ldap');
    }

    /**
     * Verify credentials against the directory.
     *
     * @return array{uid: ?string, mail: string, cn: ?string}|null
     */
    public static function attempt(string $login, string $password): ?array
    {
        if (! self::enabled() || $login === '' || $password === '') {
            return null;
        }

        $baseDn = (string) config('ldap.base_dn');
        if ($baseDn === '') {
            Log::warning('LDAP is enabled but ldap.base_dn is empty; skipping LDAP authentication.');

            return null;
        }

        $connection = self::connect();
        if ($connection === null) {
            return null;
        }

        try {
            // Anonymous lookup: only used to find the DN, never trusted for the password.
            if (! @ldap_bind($connection)) {
                Log::warning('LDAP anonymous bind failed.');

                return null;
            }

            $filter = sprintf(
                '(|(mail=%s)(uid=%s))',
                ldap_escape($login, '', LDAP_ESCAPE_FILTER),
                ldap_escape($login, '', LDAP_ESCAPE_FILTER)
            );

            $search = @ldap_search($connection, $baseDn, $filter, ['uid', 'mail', 'cn', 'displayName'], 0, 2);
            if ($search === false) {
                return null;
            }

            $entries = @ldap_get_entries($connection, $search);
            if (! $entries || $entries['count'] !== 1 || empty($entries[0]['mail'][0])) {
                // No match, or an ambiguous identifier: refuse rather than guess.
                return null;
            }

            $entry = $entries[0];

            // The password check: a bind as the user's own DN.
            if (! @ldap_bind($connection, $entry['dn'], $password)) {
                return null;
            }

            return [
                'uid' => $entry['uid'][0] ?? null,
                'mail' => $entry['mail'][0],
                'cn' => $entry['displayName'][0] ?? ($entry['cn'][0] ?? null),
            ];
        } finally {
            @ldap_unbind($connection);
        }
    }

    /**
     * Authenticate against LDAP and start the session for the matching local user.
     */
    public static function login(string $login, string $password, bool $remember = false): bool
    {
        $entry = self::attempt($login, $password);
        if ($entry === null) {
            return false;
        }

        $user = User::where('email', $entry['mail'])->first();

        if ($user === null) {
            if (! config('ldap.auto_provision')) {
                return false;
            }

            $user = self::provision($entry);
        }

        // The directory proved the password, but a blocked account stays blocked.
        if ($user === null || $user->block === 'yes') {
            return false;
        }

        Auth::login($user, $remember);

        return true;
    }

    /**
     * Create the local account backing an LDAP identity.
     */
    protected static function provision(array $entry): ?User
    {
        if (empty($entry['mail'])) {
            return null;
        }

        return User::create([
            'name' => $entry['cn'] ?: ($entry['uid'] ?: $entry['mail']),
            'email' => $entry['mail'],
            'email_verified_at' => now(),
            'password' => null,
            'littlelink_name' => self::handle($entry['uid'] ?: $entry['mail']),
            'littlelink_description' => '',
            'role' => 'user',
            'block' => 'no',
            'image' => json_encode([
                'checkmark' => true,
                'disable-sharebtn' => false,
                'links-new-tab' => true,
            ]),
        ]);
    }

    /**
     * A unique handle for the user's public page.
     */
    protected static function handle(string $identifier): string
    {
        $base = preg_replace('/[^A-Za-z0-9._-]/', '', strtolower(explode('@', $identifier)[0]));
        if ($base === '') {
            $base = 'user';
        }

        $handle = $base;
        $suffix = 1;
        while (User::where('littlelink_name', $handle)->exists()) {
            $handle = $base . $suffix++;
            if ($suffix > 50) {
                $handle = $base . bin2hex(random_bytes(3));
                break;
            }
        }

        return $handle;
    }

    /**
     * @return resource|\LDAP\Connection|null
     */
    protected static function connect()
    {
        $host = (string) config('ldap.host');
        $port = (int) config('ldap.port');
        $scheme = $port === 636 ? 'ldaps' : 'ldap';

        $connection = @ldap_connect(sprintf('%s://%s:%d', $scheme, $host, $port));
        if ($connection === false) {
            Log::warning('Could not connect to the LDAP server.');

            return null;
        }

        ldap_set_option($connection, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($connection, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($connection, LDAP_OPT_NETWORK_TIMEOUT, (int) config('ldap.timeout', 5));

        if (config('ldap.tls_verify')) {
            ldap_set_option($connection, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_DEMAND);

            $caCert = config('ldap.ca_cert');
            if (is_string($caCert) && is_readable($caCert)) {
                ldap_set_option($connection, LDAP_OPT_X_TLS_CACERTFILE, $caCert);
            }
        } else {
            ldap_set_option($connection, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_NEVER);
        }

        return $connection;
    }
}
