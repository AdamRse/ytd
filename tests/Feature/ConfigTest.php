<?php

declare(strict_types=1);

// Charge config/ytd.php avec les variables d'environnement données (les autres YTD_* sont retirées).
function loadYtdConfig(array $env): array
{
    $keys = [
        'YTD_PASSWORD_HASH', 'YTD_STORAGE_MAX_MB', 'YTD_FILE_MAX_MB', 'YTD_EPHEMERAL_TTL_MINUTES',
        'YTD_WORKERS', 'YTD_JOB_TIMEOUT', 'YTD_YTDLP_BIN', 'YTD_YTDLP_AUTO_UPDATE',
    ];
    $backup = [];

    foreach ($keys as $key) {
        $backup[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)];
        unset($_ENV[$key], $_SERVER[$key]);
        putenv($key);

        if (array_key_exists($key, $env)) {
            $_ENV[$key] = $_SERVER[$key] = $env[$key];
            putenv("{$key}={$env[$key]}");
        }
    }

    try {
        return require config_path('ytd.php');
    } finally {
        foreach ($backup as $key => [$envValue, $serverValue, $putenvValue]) {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
            if ($envValue !== null) {
                $_ENV[$key] = $envValue;
            }
            if ($serverValue !== null) {
                $_SERVER[$key] = $serverValue;
            }
            if ($putenvValue !== false) {
                putenv("{$key}={$putenvValue}");
            }
        }
    }
}

it('uses defaults when env is empty', function () {
    expect(loadYtdConfig([]))->toBe([
        'password_hash' => '',
        'storage_max_mb' => 5120,
        'file_max_mb' => 2048,
        'ephemeral_ttl' => 60,
        'workers' => 1,
        'job_timeout' => 3600,
        'ytdlp_bin' => '/usr/local/bin/yt-dlp',
        'ytdlp_auto_update' => true,
        'downloads_path' => storage_path('app/downloads'),
        'sse' => ['max_seconds' => 120, 'interval' => 1, 'ping_seconds' => 15],
    ]);
});

it('reads values from env', function (string $env, string $value, string $key, mixed $expected) {
    expect(loadYtdConfig([$env => $value])[$key])->toBe($expected);
})->with([
    'password hash' => ['YTD_PASSWORD_HASH', '$2y$12$abc', 'password_hash', '$2y$12$abc'],
    'storage max' => ['YTD_STORAGE_MAX_MB', '100', 'storage_max_mb', 100],
    'file max' => ['YTD_FILE_MAX_MB', '50', 'file_max_mb', 50],
    'ephemeral ttl' => ['YTD_EPHEMERAL_TTL_MINUTES', '15', 'ephemeral_ttl', 15],
    'workers' => ['YTD_WORKERS', '3', 'workers', 3],
    'job timeout' => ['YTD_JOB_TIMEOUT', '120', 'job_timeout', 120],
    'ytdlp bin' => ['YTD_YTDLP_BIN', '/opt/ytdlp/yt-dlp', 'ytdlp_bin', '/opt/ytdlp/yt-dlp'],
    'auto update off' => ['YTD_YTDLP_AUTO_UPDATE', 'false', 'ytdlp_auto_update', false],
]);

it('has a git-kept downloads directory', function () {
    expect(config('ytd.downloads_path'))->toBe(storage_path('app/downloads'))
        ->and(is_dir(config('ytd.downloads_path')))->toBeTrue()
        ->and(file_exists(config('ytd.downloads_path').'/.gitignore'))->toBeTrue();
});
