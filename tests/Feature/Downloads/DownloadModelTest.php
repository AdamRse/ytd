<?php

declare(strict_types=1);

use App\Enums\DownloadStatus;
use App\Models\Download;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/ytd-test-'.Str::random(8);
    File::ensureDirectoryExists($this->dir);
    config(['ytd.downloads_path' => $this->dir]);
});

afterEach(fn () => File::deleteDirectory($this->dir));

it('uses an ulid primary key and casts attributes', function () {
    $download = Download::factory()->done(2048)->create(['ephemeral' => 1, 'cancel_requested' => 0])->fresh();

    expect(Str::isUlid($download->id))->toBeTrue()
        ->and($download->status)->toBe(DownloadStatus::Done)
        ->and($download->options)->toBe(['container' => 'mp4', 'height' => 'best', 'mode' => 'video'])
        ->and($download->ephemeral)->toBeTrue()
        ->and($download->cancel_requested)->toBeFalse()
        ->and($download->progress)->toBe(100.0)
        ->and($download->size)->toBe(2048)
        ->and($download->finished_at)->toBeInstanceOf(Carbon::class);
});

it('defaults to a queued, non ephemeral download without file', function () {
    $download = Download::factory()->create()->fresh();

    expect($download->status)->toBe(DownloadStatus::Queued)
        ->and($download->ephemeral)->toBeFalse()
        ->and($download->cancel_requested)->toBeFalse()
        ->and($download->progress)->toBeNull()
        ->and($download->absolutePath())->toBeNull()
        ->and($download->fileExists())->toBeFalse();
});

it('resolves the file inside the downloads directory', function () {
    $download = Download::factory()->done()->create(['file_path' => 'abc.mp4']);

    expect($download->absolutePath())->toBe($this->dir.'/abc.mp4')
        ->and($download->fileExists())->toBeFalse();

    File::put($this->dir.'/abc.mp4', 'x');

    expect($download->fileExists())->toBeTrue();
});
