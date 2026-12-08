<?php

declare(strict_types=1);

use App\Enums\DownloadStatus;
use App\Jobs\DownloadJob;
use App\Models\Download;
use App\Services\Downloads\CacheKey;
use App\Services\YtDlp\DownloadOptions;
use App\Services\YtDlp\ProbeResult;
use App\Services\YtDlp\YtDlpContract;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Fakes\FakeYtDlp;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/ytd-test-'.Str::random(8);
    config(['ytd.downloads_path' => $this->dir, 'ytd.storage_max_mb' => 10, 'ytd.file_max_mb' => 8]);

    $this->fake = FakeYtDlp::withFixture('youtube');
    app()->instance(YtDlpContract::class, $this->fake);

    $this->probe = ProbeResult::fromArray(FakeYtDlp::fixture('youtube'));
    $options = DownloadOptions::canonical($this->probe, ['mode' => 'video', 'height' => 720]);
    $this->download = Download::factory()->create([
        'url' => $this->probe->webpageUrl,
        'extractor' => $this->probe->extractor,
        'source_id' => $this->probe->id,
        'title' => 'Vidéo: test/1',
        'options' => $options,
        'cache_key' => CacheKey::for($this->probe, $options),
    ]);
});

afterEach(fn () => File::deleteDirectory($this->dir));

function runJob(): Download
{
    $job = new DownloadJob(test()->download, test()->probe);
    app()->call([$job, 'handle']);

    return test()->download->fresh();
}

function partials(): array
{
    return File::glob(test()->dir.'/'.test()->download->id.'.*');
}

it('is queued on the downloads queue with the configured timeout', function () {
    Queue::fake();
    config(['ytd.job_timeout' => 1234]);

    DownloadJob::dispatch($this->download, $this->probe);

    Queue::assertPushedOn(DownloadJob::QUEUE, DownloadJob::class, fn (DownloadJob $job) => $job->timeout === 1234
        && $job->tries === 1 && $job->download->is($this->download));
});

it('downloads the file and marks it done', function () {
    $download = runJob();

    expect($download)
        ->status->toBe(DownloadStatus::Done)
        ->progress->toBe(100.0)
        ->file_path->toBe($download->id.'.mp4')
        ->file_name->toBe('Vidéo test 1.mp4')
        ->size->toBe(1024)
        ->ephemeral->toBeFalse()
        ->error->toBeNull()
        ->finished_at->not->toBeNull()
        ->and(File::exists($this->dir.'/'.$download->id.'.mp4'))->toBeTrue();
});

it('passes the url and format arguments to yt-dlp', function () {
    runJob();

    $call = $this->fake->downloads[0];
    expect($call['url'])->toBe($this->probe->webpageUrl)
        ->and($call['args'])->toContain('bv*[height<=720]+ba/b[height<=720]')
        ->and($call['args'])->toContain($this->dir.'/'.$this->download->id.'.%(ext)s');
});

it('writes progress at most once per second and tracks processing', function () {
    $seen = [];
    $snapshot = function () use (&$seen) {
        $row = Download::find(test()->download->id);
        $seen[] = [$row->status, $row->progress, $row->speed, $row->eta];
    };

    $this->freezeTime();
    $this->fake->scriptDownload([
        'YTDP 100 1000 NA 50 9',
        $snapshot,
        'YTDP 200 1000 NA 60 8', // < 1 s : ignorée
        $snapshot,
        fn () => test()->travel(1)->seconds(),
        'YTDP 300 1000 NA 70 7',
        $snapshot,
        '[Merger] Merging formats into "{file}"',
        $snapshot,
        'YTDF {file}',
    ]);

    runJob();

    expect($seen)->toBe([
        [DownloadStatus::Running, 10.0, 50, 9],
        [DownloadStatus::Running, 10.0, 50, 9],
        [DownloadStatus::Running, 30.0, 70, 7],
        [DownloadStatus::Processing, null, null, null],
    ]);
});

it('cancels when requested during the download and removes partial files', function () {
    $this->fake->scriptDownload([
        'YTDP 100 1000 NA 50 9',
        fn () => Download::whereKey(test()->download->id)->update(['cancel_requested' => true]),
        'YTDP 200 1000 NA 50 9',
        'YTDF {file}',
    ]);

    $download = runJob();

    expect($download)->status->toBe(DownloadStatus::Cancelled)
        ->file_path->toBeNull()
        ->finished_at->not->toBeNull()
        ->and(partials())->toBe([]);
});

it('does not start a download cancelled while queued', function () {
    $this->download->update(['cancel_requested' => true]);

    $download = runJob();

    expect($download->status)->toBe(DownloadStatus::Cancelled)
        ->and($this->fake->downloads)->toBe([]);
});

it('ignores a download that is no longer queued', function (DownloadStatus $status) {
    $this->download->update(['status' => $status]);

    expect(runJob()->status)->toBe($status)
        ->and($this->fake->downloads)->toBe([]);
})->with([DownloadStatus::Running, DownloadStatus::Done, DownloadStatus::Cancelled]);

it('marks a yt-dlp error as failed with its message and removes partial files', function () {
    $this->fake->failDownload(__('ytd.errors.private'));

    $download = runJob();

    expect($download)->status->toBe(DownloadStatus::Failed)
        ->error->toBe(__('ytd.errors.private'))
        ->and(partials())->toBe([]);
});

it('explains a successful exit without file from the output', function (array $lines, string $error) {
    $this->fake->scriptDownload($lines);

    $download = runJob();

    expect($download)->status->toBe(DownloadStatus::Failed)
        ->error->toBe($error)
        ->and(partials())->toBe([]);
})->with([
    'max-filesize' => [['[download] File is larger than max-filesize (9999999999 bytes > 8388608 bytes). Aborting.'], 'Le fichier est trop volumineux (maximum : 8 Mo).'],
    'unknown' => [['[youtube] something'], 'Le téléchargement a échoué.'],
]);

it('applies storage rules at the end', function () {
    $this->fake->scriptDownload(['YTDF {file}'], size: 8 * 1024 * 1024 + 1);

    $download = runJob();

    expect($download)->status->toBe(DownloadStatus::Failed)
        ->error->toBe(__('ytd.errors.too_large', ['max' => 8]))
        ->and(partials())->toBe([]);
});

it('evicts older kept files to make room', function () {
    File::ensureDirectoryExists($this->dir);
    $old = Download::factory()->done(10 * 1024 * 1024)->create(['finished_at' => now()->subDay()]);
    File::put($old->absolutePath(), 'x');

    runJob();

    expect($old->fresh()->status)->toBe(DownloadStatus::Failed)
        ->and($this->download->fresh()->status)->toBe(DownloadStatus::Done);
});

it('marks the download failed on an unexpected failure', function () {
    $this->download->update(['status' => DownloadStatus::Running]);
    File::ensureDirectoryExists($this->dir);
    File::put($this->dir.'/'.$this->download->id.'.mp4.part', 'x');

    (new DownloadJob($this->download, $this->probe))->failed(new RuntimeException('boom'));

    expect($this->download->fresh())->status->toBe(DownloadStatus::Failed)
        ->error->toBe(__('ytd.errors.download_failed'))
        ->and(partials())->toBe([]);
});

it('keeps a terminal status on an unexpected failure', function () {
    $this->download->update(['status' => DownloadStatus::Done]);

    (new DownloadJob($this->download, $this->probe))->failed(new RuntimeException('boom'));

    expect($this->download->fresh()->status)->toBe(DownloadStatus::Done);
});

it('does not run when the download was cancelled after being picked up', function () {
    // Annulation concurrente : la ligne n'est plus « queued » au moment de la transition.
    $job = new DownloadJob($this->download, $this->probe);
    Download::whereKey($this->download->id)->update(['status' => DownloadStatus::Cancelled]);

    app()->call([$job, 'handle']);

    expect($this->download->fresh()->status)->toBe(DownloadStatus::Cancelled)
        ->and($this->fake->downloads)->toBe([]);
});
