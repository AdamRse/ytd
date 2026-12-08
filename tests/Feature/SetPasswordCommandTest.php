<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->envDir = sys_get_temp_dir().'/ytd-env-'.uniqid();
    mkdir($this->envDir);
    $this->envFile = $this->envDir.'/.env';
    $this->originalEnvPath = app()->environmentPath();
    app()->useEnvironmentPath($this->envDir);
});

afterEach(function () {
    app()->useEnvironmentPath($this->originalEnvPath);
    @unlink($this->envFile);
    @rmdir($this->envDir);
});

// Extrait le hash écrit dans le .env temporaire.
function writtenHash(string $file): string
{
    preg_match("/^YTD_PASSWORD_HASH='(.+)'$/m", (string) file_get_contents($file), $m);

    return $m[1] ?? '';
}

it('replaces the existing hash in .env', function () {
    file_put_contents($this->envFile, "APP_NAME=YTD\nYTD_PASSWORD_HASH=''\nYTD_WORKERS=1\n");

    $this->artisan('ytd:password')
        ->expectsQuestion(__('ytd.password_command.ask'), 'long-password')
        ->expectsQuestion(__('ytd.password_command.confirm'), 'long-password')
        ->assertSuccessful();

    $content = file_get_contents($this->envFile);

    expect(substr_count($content, 'YTD_PASSWORD_HASH='))->toBe(1)
        ->and($content)->toStartWith("APP_NAME=YTD\nYTD_PASSWORD_HASH='")
        ->and($content)->toEndWith("'\nYTD_WORKERS=1\n")
        ->and(Hash::check('long-password', writtenHash($this->envFile)))->toBeTrue();
});

it('appends the hash when the key is missing', function () {
    file_put_contents($this->envFile, 'APP_NAME=YTD');

    $this->artisan('ytd:password')
        ->expectsQuestion(__('ytd.password_command.ask'), 'long-password')
        ->expectsQuestion(__('ytd.password_command.confirm'), 'long-password')
        ->assertSuccessful();

    expect(file_get_contents($this->envFile))->toStartWith("APP_NAME=YTD\nYTD_PASSWORD_HASH='")
        ->and(Hash::check('long-password', writtenHash($this->envFile)))->toBeTrue();
});

it('only prints the hash with --show', function () {
    file_put_contents($this->envFile, "YTD_PASSWORD_HASH=''\n");

    $this->artisan('ytd:password --show')
        ->expectsQuestion(__('ytd.password_command.ask'), 'long-password')
        ->expectsQuestion(__('ytd.password_command.confirm'), 'long-password')
        ->expectsOutputToContain('$2y$')
        ->assertSuccessful();

    expect(file_get_contents($this->envFile))->toBe("YTD_PASSWORD_HASH=''\n");
});

it('fails when confirmation does not match', function () {
    file_put_contents($this->envFile, "YTD_PASSWORD_HASH=''\n");

    $this->artisan('ytd:password')
        ->expectsQuestion(__('ytd.password_command.ask'), 'long-password')
        ->expectsQuestion(__('ytd.password_command.confirm'), 'other-password')
        ->expectsOutputToContain(__('ytd.password_command.mismatch'))
        ->assertFailed();

    expect(file_get_contents($this->envFile))->toBe("YTD_PASSWORD_HASH=''\n");
});

it('rejects a password shorter than 8 characters', function () {
    file_put_contents($this->envFile, "YTD_PASSWORD_HASH=''\n");

    $this->artisan('ytd:password')
        ->expectsQuestion(__('ytd.password_command.ask'), 'short')
        ->expectsOutputToContain(__('ytd.password_command.too_short', ['min' => 8]))
        ->assertFailed();

    expect(file_get_contents($this->envFile))->toBe("YTD_PASSWORD_HASH=''\n");
});

it('fails when .env does not exist', function () {
    $this->artisan('ytd:password')
        ->expectsQuestion(__('ytd.password_command.ask'), 'long-password')
        ->expectsQuestion(__('ytd.password_command.confirm'), 'long-password')
        ->assertFailed();
});
