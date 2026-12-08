<?php

declare(strict_types=1);

$readEnv = static function (string $key): string {
    $value = getenv($key);
    if ($value !== false && $value !== '') {
        return $value;
    }

    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return (string) $_ENV[$key];
    }

    if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
        return (string) $_SERVER[$key];
    }

    return '';
};

$setEnv = static function (string $key, string $value): void {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
};

$setDefaultEnv = static function (string $key, string $value) use ($readEnv, $setEnv): void {
    if ($readEnv($key) === '') {
        $setEnv($key, $value);
    }
};

$isVercel = $readEnv('VERCEL') !== '' || is_dir('/var/task');

if ($isVercel) {
    $storagePath = '/tmp/storage';
    $bootstrapCachePath = '/tmp/bootstrap';

    foreach ([
        $bootstrapCachePath,
        $storagePath.'/app/private',
        $storagePath.'/app/public',
        $storagePath.'/framework/cache/data',
        $storagePath.'/framework/sessions',
        $storagePath.'/framework/views',
        $storagePath.'/logs',
    ] as $dir) {
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("Unable to create writable directory: {$dir}");
        }
    }

    $setDefaultEnv('APP_ENV', 'production');
    $setDefaultEnv('APP_DEBUG', 'false');
    $setDefaultEnv('LOG_CHANNEL', 'stderr');
    $setDefaultEnv('SESSION_DRIVER', 'cookie');
    $setDefaultEnv('CACHE_STORE', 'array');

    if ($vercelHost = ($readEnv('VERCEL_PROJECT_PRODUCTION_URL') ?: $readEnv('VERCEL_URL'))) {
        $setDefaultEnv('APP_URL', 'https://'.$vercelHost);
    }

    // Serverless filesystem outside /tmp is read-only; redirect writable Laravel paths to /tmp.
    $setEnv('LARAVEL_STORAGE_PATH', $storagePath);
    $setEnv('VIEW_COMPILED_PATH', $storagePath.'/framework/views');
    $setEnv('APP_CONFIG_CACHE', $bootstrapCachePath.'/config.php');
    $setEnv('APP_EVENTS_CACHE', $bootstrapCachePath.'/events.php');
    $setEnv('APP_PACKAGES_CACHE', $bootstrapCachePath.'/packages.php');
    $setEnv('APP_ROUTES_CACHE', $bootstrapCachePath.'/routes.php');
    $setEnv('APP_SERVICES_CACHE', $bootstrapCachePath.'/services.php');

    $dbConnection = $readEnv('DB_CONNECTION') ?: 'sqlite';
    $dbDatabase = $readEnv('DB_DATABASE');
    $dbUrl = $readEnv('DB_URL');

    if ($dbConnection === 'pgsql' && $dbUrl === '' && ($databaseUrl = $readEnv('DATABASE_URL')) !== '') {
        $setEnv('DB_URL', $databaseUrl);
        $dbUrl = $databaseUrl;
    }

    if ($dbConnection === 'sqlite' && $dbDatabase === '' && $dbUrl === '') {
        $sourceSqlite = __DIR__.'/../database/database.sqlite';
        $tmpSqlite = '/tmp/database.sqlite';

        if (! file_exists($tmpSqlite) && is_file($sourceSqlite)) {
            copy($sourceSqlite, $tmpSqlite);
        }

        $setEnv('DB_DATABASE', $tmpSqlite);
    }

    if ($readEnv('APP_KEY') === '') {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        echo "APP_KEY is not configured in Vercel Environment Variables.\n"
            ."Open Vercel Project -> Settings -> Environment Variables, add APP_KEY (generated via `php artisan key:generate --show`), then redeploy.";
        exit(1);
    }
}

// Normalize CGI/built-in server variables so Laravel resolves routes from `/` instead of `/api`.
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['DOCUMENT_ROOT'] = __DIR__.'/../public';
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/../public/index.php';

require __DIR__.'/../public/index.php';
