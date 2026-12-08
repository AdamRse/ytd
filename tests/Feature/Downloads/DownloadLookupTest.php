<?php

declare(strict_types=1);

use App\Enums\DownloadStatus;
use App\Models\Download;
use App\Services\Downloads\DownloadLookup;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/ytd-test-'.Str::random(8);
    File::ensureDirectoryExists($this->dir);
    config(['ytd.downloads_path' => $this->dir]);
    $this->key = sha1('key');
});

afterEach(fn () => File::deleteDirectory($this->dir));

function doneWithFile(string $key): Download
{
    $download = Download::factory()->done()->create(['cache_key' => $key]);
    File::put($download->absolutePath(), 'video');

    return $download;
}

it('returns a done download whose file exists', function () {
    $download = doneWithFile($this->key);

    expect(app(DownloadLookup::class)->reusable($this->key)?->id)->toBe($download->id);
});

it('returns an active download to attach to', function (string $state) {
    $download = Download::factory()->state(['status' => DownloadStatus::from($state)])
        ->create(['cache_key' => $this->key]);

    expect(app(DownloadLookup::class)->reusable($this->key)?->id)->toBe($download->id);
})->with(['queued', 'running', 'processing']);

it('returns null when nothing matches', function () {
    Download::factory()->failed()->create(['cache_key' => $this->key]);
    Download::factory()->state(['status' => DownloadStatus::Cancelled])->create(['cache_key' => $this->key]);
    doneWithFile(sha1('other'));
    Download::factory()->running()->create(['cache_key' => sha1('other')]);

    expect(app(DownloadLookup::class)->reusable($this->key))->toBeNull();
});

it('marks a done download with a missing file as expired', function () {
    $download = Download::factory()->done()->create(['cache_key' => $this->key]);

    expect(app(DownloadLookup::class)->reusable($this->key))->toBeNull();

    $download->refresh();
    expect($download->status)->toBe(DownloadStatus::Failed)
        ->and($download->error)->toBe(__('ytd.errors.expired'))
        ->and($download->file_path)->toBeNull();
});

it('falls back to an active download when the done file is missing', function () {
    Download::factory()->done()->create(['cache_key' => $this->key]);
    $running = Download::factory()->running()->create(['cache_key' => $this->key]);

    expect(app(DownloadLookup::class)->reusable($this->key)?->id)->toBe($running->id);
});

it('prefers a done download over an active one', function () {
    Download::factory()->running()->create(['cache_key' => $this->key]);
    $done = doneWithFile($this->key);

    expect(app(DownloadLookup::class)->reusable($this->key)?->id)->toBe($done->id);
});
