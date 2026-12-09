<?php

declare(strict_types=1);

use App\Enums\DownloadStatus;
use App\Models\Download;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/ytd-cleanup-'.Str::random(8);
    File::ensureDirectoryExists($this->dir);
    config(['ytd.downloads_path' => $this->dir, 'ytd.ephemeral_ttl' => 60, 'ytd.job_timeout' => 3600]);
});

afterEach(fn () => File::deleteDirectory($this->dir));

// Crée un fichier dans le dossier de téléchargements de test.
function cleanupTouch(string $dir, string $name): string
{
    $path = $dir.DIRECTORY_SEPARATOR.$name;
    file_put_contents($path, 'x');

    return $path;
}

// Téléchargement terminé avec son fichier sur disque.
function cleanupDoneWithFile(string $dir, array $attributes = []): Download
{
    $download = Download::factory()->done()->create($attributes);
    cleanupTouch($dir, $download->file_path);

    return $download;
}

it('expires ephemeral files past their TTL', function () {
    $expired = cleanupDoneWithFile($this->dir, ['ephemeral' => true, 'finished_at' => now()->subMinutes(61)]);
    $fresh = cleanupDoneWithFile($this->dir, ['ephemeral' => true, 'finished_at' => now()->subMinutes(59)]);

    $this->artisan('ytd:cleanup')->assertSuccessful();

    expect($expired->refresh())
        ->status->toBe(DownloadStatus::Failed)
        ->error->toBe(__('ytd.errors.expired'))
        ->file_path->toBeNull()
        ->and(File::glob($this->dir.'/'.$expired->id.'*'))->toBeEmpty()
        ->and($fresh->refresh()->status)->toBe(DownloadStatus::Done)
        ->and($fresh->fileExists())->toBeTrue();
});

it('expires served ephemeral downloads and deletes any leftover file', function () {
    $served = cleanupDoneWithFile($this->dir, ['ephemeral' => true, 'served_at' => now()]);
    $path = $served->absolutePath();

    $this->artisan('ytd:cleanup')->assertSuccessful();

    expect($served->refresh())
        ->status->toBe(DownloadStatus::Failed)
        ->file_path->toBeNull()
        ->and(is_file($path))->toBeFalse();
});

it('keeps served non-ephemeral files', function () {
    $kept = cleanupDoneWithFile($this->dir, ['served_at' => now()->subDay(), 'finished_at' => now()->subDay()]);

    $this->artisan('ytd:cleanup')->assertSuccessful();

    expect($kept->refresh()->status)->toBe(DownloadStatus::Done)
        ->and($kept->fileExists())->toBeTrue();
});

it('fails stale active downloads and deletes their partial files', function (string $state) {
    $stale = Download::factory()->create(['status' => $state]);
    Download::query()->whereKey($stale->id)->update(['updated_at' => now()->subSeconds(3600 + 301)]);
    $partial = cleanupTouch($this->dir, $stale->id.'.f137.mp4.part');

    $this->artisan('ytd:cleanup')->assertSuccessful();

    expect($stale->refresh())
        ->status->toBe(DownloadStatus::Failed)
        ->error->toBe(__('ytd.errors.interrupted'))
        ->finished_at->not->toBeNull()
        ->and(is_file($partial))->toBeFalse();
})->with(['queued', 'running', 'processing']);

it('leaves recently updated active downloads alone', function () {
    $active = Download::factory()->running()->create();
    Download::query()->whereKey($active->id)->update(['updated_at' => now()->subSeconds(3600 + 299)]);
    $partial = cleanupTouch($this->dir, $active->id.'.mp4.part');

    $this->artisan('ytd:cleanup')->assertSuccessful();

    expect($active->refresh()->status)->toBe(DownloadStatus::Running)
        ->and(is_file($partial))->toBeTrue();
});

it('deletes files without a matching active or done row', function () {
    $orphan = cleanupTouch($this->dir, Str::lower((string) Str::ulid()).'.mp4');
    $failed = Download::factory()->failed()->create();
    $failedFile = cleanupTouch($this->dir, $failed->id.'.mp4');
    $kept = cleanupDoneWithFile($this->dir);
    $ephemeral = cleanupDoneWithFile($this->dir, ['ephemeral' => true]);
    $running = Download::factory()->running()->create();
    $partial = cleanupTouch($this->dir, $running->id.'.f251.webm.part');
    $dotfile = cleanupTouch($this->dir, '.gitignore');

    $this->artisan('ytd:cleanup')->assertSuccessful();

    expect(is_file($orphan))->toBeFalse()
        ->and(is_file($failedFile))->toBeFalse()
        ->and($kept->fileExists())->toBeTrue()
        ->and($ephemeral->fileExists())->toBeTrue()
        ->and(is_file($partial))->toBeTrue()
        ->and(is_file($dotfile))->toBeTrue();
});

it('purges terminal rows without file older than 30 days', function () {
    $old = fn (array $state) => Download::factory()->create([...$state, 'created_at' => now()->subDays(31)]);

    $oldFailed = $old(['status' => DownloadStatus::Failed]);
    $oldCancelled = $old(['status' => DownloadStatus::Cancelled]);
    $recentFailed = Download::factory()->failed()->create(['created_at' => now()->subDays(29)]);
    $oldKept = Download::factory()->done()->create(['created_at' => now()->subDays(31)]);
    cleanupTouch($this->dir, $oldKept->file_path);

    $this->artisan('ytd:cleanup')->assertSuccessful();

    expect(Download::find($oldFailed->id))->toBeNull()
        ->and(Download::find($oldCancelled->id))->toBeNull()
        ->and(Download::find($recentFailed->id))->not->toBeNull()
        ->and(Download::find($oldKept->id))->not->toBeNull();
});

it('prints a summary of what was cleaned', function () {
    cleanupTouch($this->dir, 'orphan.mp4');

    $this->artisan('ytd:cleanup')
        ->expectsOutput(__('ytd.cleanup_command.summary', ['ephemeral' => 0, 'stale' => 0, 'orphans' => 1, 'rows' => 0]))
        ->assertSuccessful();
});

it('runs when the downloads directory is missing', function () {
    File::deleteDirectory($this->dir);

    $this->artisan('ytd:cleanup')->assertSuccessful();
});

it('is scheduled every 15 minutes without overlapping', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'ytd:cleanup'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/15 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});
