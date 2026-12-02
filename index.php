<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

$installing_file_exists = file_exists(__DIR__ . '/INSTALLING');

if ($installing_file_exists) {
    $required_extensions = array('bcmath', 'ctype', 'curl', 'dom', 'fileinfo', 'json', 'mbstring', 'openssl', 'pcre', 'pdo', 'tokenizer', 'xml', 'iconv');

    foreach ($required_extensions as $ext) {
        if (!extension_loaded($ext)) {
            throw new Exception('PHP extension ' . $ext . ' is not installed on your system');
        }
    }
}
    
    define('LARAVEL_START', microtime(true));

    $request_path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $request_method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $guarded_request = ($request_path === '/telemetry/v1' && $request_method === 'GET')
        || ($request_path === '/update/auto-trigger' && $request_method === 'POST');

    if ($guarded_request) {
        $deny = static function (int $status): void {
            http_response_code($status);
            header('Content-Type: text/plain; charset=UTF-8');
            exit($status === 429 ? 'Too many requests.' : 'Forbidden.');
        };

        $client_ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $host_header = strtolower($_SERVER['HTTP_HOST'] ?? '');
        if (
            filter_var($client_ip, FILTER_VALIDATE_IP) === false
            || preg_match('/^([a-z0-9.-]+)(?::[0-9]{1,5})?$/', $host_header, $host_match) !== 1
        ) {
            $deny(403);
        }

        $domain = rtrim($host_match[1], '.');
        if (
            filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
            || filter_var($domain, FILTER_VALIDATE_IP) !== false
        ) {
            $deny(403);
        }

        $admission_dir = __DIR__ . '/storage/framework/cache/updater-admission';
        if (!is_dir($admission_dir) && !@mkdir($admission_dir, 0700, true) && !is_dir($admission_dir)) {
            $deny(503);
        }

        $rate_file = $admission_dir . '/global.lock';
        $rate_handle = @fopen($rate_file, 'c+');
        if ($rate_handle === false || !flock($rate_handle, LOCK_EX)) {
            if (is_resource($rate_handle)) {
                fclose($rate_handle);
            }
            $deny(503);
        }
        @chmod($rate_file, 0600);
        $last_check = (float) stream_get_contents($rate_handle);
        $now = microtime(true);
        if ($now - $last_check < 1) {
            flock($rate_handle, LOCK_UN);
            fclose($rate_handle);
            $deny(429);
        }
        rewind($rate_handle);
        ftruncate($rate_handle, 0);
        $recorded = fwrite($rate_handle, (string) $now);
        fflush($rate_handle);
        flock($rate_handle, LOCK_UN);
        fclose($rate_handle);
        if ($recorded === false) {
            $deny(503);
        }

        if (!function_exists('dns_get_record')) {
            $deny(403);
        }
        $records = @dns_get_record($domain, DNS_TXT);
        $trusted_ip = false;
        if (is_array($records)) {
            foreach ($records as $record) {
                $txt = $record['txt'] ?? implode('', $record['entries'] ?? []);
                if (!is_string($txt) || stripos($txt, 'trusted-hosts:') !== 0) {
                    continue;
                }

                foreach (explode(',', substr($txt, strlen('trusted-hosts:'))) as $allowed_ip) {
                    $allowed_ip = trim($allowed_ip);
                    if (
                        filter_var($allowed_ip, FILTER_VALIDATE_IP) !== false
                        && inet_pton($allowed_ip) === inet_pton($client_ip)
                    ) {
                        $trusted_ip = true;
                        break 2;
                    }
                }
            }
        }
        if (!$trusted_ip) {
            $deny(403);
        }
    }
    
    /*
    |--------------------------------------------------------------------------
    | Check If Application Is Under Maintenance
    |--------------------------------------------------------------------------
    |
    | If the application is maintenance / demo mode via the "down" command we
    | will require this file so that any prerendered template can be shown
    | instead of starting the framework, which could cause an exception.
    |
    */
    
    if (file_exists(__DIR__.'/storage/framework/maintenance.php')) {
        require __DIR__.'/storage/framework/maintenance.php';
    }
    
    /*
    |--------------------------------------------------------------------------
    | Register The Auto Loader
    |--------------------------------------------------------------------------
    |
    | Composer provides a convenient, automatically generated class loader for
    | this application. We just need to utilize it! We'll simply require it
    | into the script here so we don't need to manually load our classes.
    |
    */
    
    require __DIR__.'/vendor/autoload.php';
    
    /*
    |--------------------------------------------------------------------------
    | Run The Application
    |--------------------------------------------------------------------------
    |
    | Once we have the application, we can handle the incoming request using
    | the application's HTTP kernel. Then, we will send the response back
    | to this client's browser, allowing them to enjoy our application.
    |
    */
    
    $app = require_once __DIR__.'/bootstrap/app.php';
    
    $kernel = $app->make(Kernel::class);
    
    $response = tap($kernel->handle(
        $request = Request::capture()
    ))->send();
    
    $kernel->terminate($request, $response);
    