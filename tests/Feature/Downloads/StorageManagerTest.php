<?php

declare(strict_types=1);

use App\Enums\DownloadStatus;
use App\Models\Download;
use App\Services\Downloads\StorageManager;
use App\Services\YtDlp\ProbeResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Fakes\FakeYtDlp;

const MB = 1024 * 1024;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/ytd-test-'.Str::random(8);
    File::ensureDirectoryExists($this->dir);
    config(['ytd.downloads_path' => $this->dir, 'ytd.storage_max_mb' => 10, 'ytd.file_max_mb' => 8]);
});

afterEach(fn () => File::deleteDirectory($this->dir));

function storage(): StorageManager
{
    return app(StorageManager::class);
}

// Téléchargement conservé, avec son fichier sur disque.
function kept(int $mb, int $minutesAgo): Download
{
    $download = Download::factory()->done($mb * MB)->create(['finished_at' => now()->subMinutes($minutesAgo)]);
    File::put($download->absolutePath(), 'x');

    return $download;
}

// Téléchargement qui vient de finir (en cours de traitement), avec son fichier.
function finished(int $bytes): Download
{
    $download = Download::factory()->state(['status' => DownloadStatus::Processing])
        ->create(['file_path' => Str::random(10).'.mp4', 'size' => $bytes]);
    File::put($download->absolutePath(), 'x');

    return $download;
}

it('sums only kept files', function () {
    kept(2, 10);
    kept(3, 5);
    Download::factory()->done(4 * MB)->create(['ephemeral' => true]);
    Download::factory()->failed()->create(['size' => 5 * MB]);
    Download::factory()->running()->create(['size' => 6 * MB]);

    expect(storage()->keptBytes())->toBe(5 * MB);
});

it('marks a fitting file done without evicting', function () {
    $old = kept(4, 10);
    $new = finished(5 * MB);

    storage()->admit($new);

    expect($new->fresh())
        ->status->toBe(DownloadStatus::Done)
        ->ephemeral->toBeFalse()
        ->progress->toBe(100.0)
        ->finished_at->not->toBeNull()
        ->and($old->fresh()->status)->toBe(DownloadStatus::Done)
        ->and(storage()->keptBytes())->toBe(9 * MB);
});

it('evicts the oldest kept files first until it fits', function () {
    $oldest = kept(3, 30);
    $middle = kept(3, 20);
    $recent = kept(3, 10);
    $new = finished(6 * MB);

    storage()->admit($new);

    foreach ([$oldest, $middle] as $evicted) {
        expect($evicted->fresh())
            ->status->toBe(DownloadStatus::Failed)
            ->file_path->toBeNull()
            ->error->toBe(__('ytd.errors.expired'))
            ->and(File::exists($evicted->absolutePath()))->toBeFalse();
    }

    expect($recent->fresh()->status)->toBe(DownloadStatus::Done)
        ->and(File::exists($recent->absolutePath()))->toBeTrue()
        ->and($new->fresh()->status)->toBe(DownloadStatus::Done)
        ->and(storage()->keptBytes())->toBe(9 * MB);
});

it('never evicts the new file', function () {
    $new = finished(8 * MB);
    $other = kept(5, 10);

    storage()->admit($new);

    expect($new->fresh())->status->toBe(DownloadStatus::Done)->ephemeral->toBeFalse()
        ->and(File::exists($new->absolutePath()))->toBeTrue()
        ->and($other->fresh()->status)->toBe(DownloadStatus::Failed);
});

it('makes a file larger than the storage limit ephemeral and evicts nothing', function () {
    config(['ytd.file_max_mb' => 50]);
    $old = kept(5, 10);
    $new = finished(11 * MB);

    storage()->admit($new);

    expect($new->fresh())->status->toBe(DownloadStatus::Done)->ephemeral->toBeTrue()
        ->and($old->fresh()->status)->toBe(DownloadStatus::Done)
        ->and(File::exists($old->absolutePath()))->toBeTrue();
});

it('rejects and deletes a file larger than file_max', function () {
    $old = kept(5, 10);
    $new = finished(8 * MB + 1);
    $path = $new->absolutePath();

    storage()->admit($new);

    expect($new->fresh())
        ->status->toBe(DownloadStatus::Failed)
        ->error->toBe(__('ytd.errors.too_large', ['max' => 8]))
        ->file_path->toBeNull()
        ->and(File::exists($path))->toBeFalse()
        ->and($old->fresh()->status)->toBe(DownloadStatus::Done);
});

it('pre-checks the lower video size estimate against file_max', function (int $fileMaxMb, array $options, bool $exceeds) {
    config(['ytd.file_max_mb' => $fileMaxMb]);
    $probe = ProbeResult::fromArray(FakeYtDlp::fixture('youtube'));

    expect(storage()->exceedsFileMax($probe, $options))->toBe($exceeds);
})->with([
    // tailles en octets, limite en Mio. 1080 : seul 248 connu (52e6) + plus petit audio (139, 1,29e6) ≈ 50,8 Mio
    'best over' => [50, ['container' => 'mp4', 'height' => 'best', 'mode' => 'video'], true],
    'best under' => [51, ['container' => 'mp4', 'height' => 'best', 'mode' => 'video'], false],
    // 720 : min(136 21e6, 247 19e6) + 1,29e6 ≈ 19,35 Mio
    '720 over' => [19, ['container' => 'mp4', 'height' => 720, 'mode' => 'video'], true],
    '720 under' => [20, ['container' => 'mp4', 'height' => 720, 'mode' => 'video'], false],
    // 480 → hauteur retenue 360 : min(134 + audio = 7,39e6 o ≈ 7,05 Mio, 18 combiné 9,8e6 o)
    '480 → 360 over' => [7, ['container' => 'mp4', 'height' => 480, 'mode' => 'video'], true],
    '480 → 360 under' => [8, ['container' => 'mp4', 'height' => 480, 'mode' => 'video'], false],
    'no height available' => [1, ['container' => 'mp4', 'height' => 100, 'mode' => 'video'], false],
    'audio skipped' => [1, ['audio_format' => 'mp3', 'audio_quality' => 'best', 'mode' => 'audio'], false],
]);

it('skips the pre-check when sizes are unknown or outside youtube', function () {
    config(['ytd.file_max_mb' => 1]);
    $json = FakeYtDlp::fixture('youtube');
    $json['formats'] = array_map(fn (array $f) => [...$f, 'filesize' => null, 'filesize_approx' => null], $json['formats']);

    expect(storage()->exceedsFileMax(ProbeResult::fromArray($json), ['container' => 'mp4', 'height' => 'best', 'mode' => 'video']))->toBeFalse()
        ->and(storage()->exceedsFileMax(ProbeResult::fromArray(FakeYtDlp::fixture('instagram')), []))->toBeFalse();
});
