<?php

declare(strict_types=1);

use App\Enums\DownloadStatus;
use App\Jobs\DownloadJob;
use App\Models\Download;
use App\Services\Downloads\CacheKey;
use App\Services\YtDlp\ProbeResult;
use App\Services\YtDlp\ProbeStore;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Fakes\FakeYtDlp;

beforeEach(function () {
    Queue::fake();
    $this->dir = sys_get_temp_dir().'/ytd-test-'.Str::random(8);
    File::ensureDirectoryExists($this->dir);
    config(['ytd.downloads_path' => $this->dir, 'ytd.file_max_mb' => 2048]);
});

afterEach(fn () => File::deleteDirectory($this->dir));

function token(string $fixture = 'youtube'): string
{
    return app(ProbeStore::class)->put(ProbeResult::fromArray(FakeYtDlp::fixture($fixture)));
}

function videoKey(): string
{
    return CacheKey::for(ProbeResult::fromArray(FakeYtDlp::fixture('youtube')), ['container' => 'mp4', 'height' => 720, 'mode' => 'video']);
}

describe('store', function () {
    it('creates a queued download and dispatches the job', function () {
        $response = grantAccess()->postJson('/downloads', ['token' => token(), 'options' => ['mode' => 'video', 'height' => '720']])
            ->assertCreated()
            ->assertJson(['status' => 'queued']);

        $download = Download::findOrFail($response->json('id'));
        expect($download)
            ->url->toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ')
            ->extractor->toBe('Youtube')
            ->source_id->toBe('dQw4w9WgXcQ')
            ->title->toBe('Vidéo de test')
            ->options->toBe(['container' => 'mp4', 'height' => 720, 'mode' => 'video'])
            ->cache_key->toBe(videoKey())
            ->status->toBe(DownloadStatus::Queued);

        Queue::assertPushedOn(DownloadJob::QUEUE, DownloadJob::class, fn (DownloadJob $job) => $job->download->is($download)
            && $job->probe->id === 'dQw4w9WgXcQ');
    });

    it('creates a download without options for other sites', function () {
        $response = grantAccess()->postJson('/downloads', ['token' => token('instagram'), 'options' => ['mode' => 'audio']])
            ->assertCreated();

        expect(Download::findOrFail($response->json('id'))->options)->toBe([]);
    });

    it('reuses a done download whose file exists', function () {
        $done = Download::factory()->done()->create(['cache_key' => videoKey()]);
        File::put($done->absolutePath(), 'x');

        grantAccess()->postJson('/downloads', ['token' => token(), 'options' => ['mode' => 'video', 'height' => 720]])
            ->assertOk()
            ->assertExactJson(['id' => $done->id, 'status' => 'done']);

        Queue::assertNothingPushed();
        expect(Download::count())->toBe(1);
    });

    it('attaches to an active download', function () {
        $running = Download::factory()->running()->create(['cache_key' => videoKey()]);

        grantAccess()->postJson('/downloads', ['token' => token(), 'options' => ['mode' => 'video', 'height' => 720]])
            ->assertOk()
            ->assertExactJson(['id' => $running->id, 'status' => 'running']);

        Queue::assertNothingPushed();
    });

    it('starts again when the done file is missing', function () {
        $gone = Download::factory()->done()->create(['cache_key' => videoKey()]);

        grantAccess()->postJson('/downloads', ['token' => token(), 'options' => ['mode' => 'video', 'height' => 720]])
            ->assertCreated();

        expect($gone->fresh()->status)->toBe(DownloadStatus::Failed);
        Queue::assertPushed(DownloadJob::class);
    });

    it('rejects a download estimated larger than file_max', function () {
        config(['ytd.file_max_mb' => 10]);

        grantAccess()->postJson('/downloads', ['token' => token(), 'options' => ['mode' => 'video', 'height' => 'best']])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Le fichier est trop volumineux (maximum : 10 Mo).');

        Queue::assertNothingPushed();
        expect(Download::count())->toBe(0);
    });

    it('rejects an expired token and invalid options', function (array $payload, string $field) {
        grantAccess()->postJson('/downloads', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        Queue::assertNothingPushed();
    })->with([
        'expired token' => fn () => [['token' => (string) Str::ulid(), 'options' => ['mode' => 'video']], 'token'],
        'bad height' => fn () => [['token' => token(), 'options' => ['mode' => 'video', 'height' => '480']], 'options.height'],
    ]);

    it('requires access', function () {
        $this->postJson('/downloads', ['token' => token(), 'options' => ['mode' => 'video']])->assertUnauthorized();

        Queue::assertNothingPushed();
    });
});

describe('cancel', function () {
    it('cancels a queued download immediately', function () {
        $download = Download::factory()->create();

        grantAccess()->postJson("/downloads/{$download->id}/cancel")
            ->assertOk()
            ->assertExactJson(['id' => $download->id, 'status' => 'cancelled']);

        expect($download->fresh())->status->toBe(DownloadStatus::Cancelled)
            ->cancel_requested->toBeTrue()
            ->finished_at->not->toBeNull();
    });

    it('requests the cancellation of an active download', function (string $status) {
        $download = Download::factory()->create(['status' => DownloadStatus::from($status)]);

        grantAccess()->postJson("/downloads/{$download->id}/cancel")
            ->assertOk()
            ->assertJson(['status' => $status]);

        expect($download->fresh()->cancel_requested)->toBeTrue();
    })->with(['running', 'processing']);

    it('leaves a terminal download untouched', function () {
        $download = Download::factory()->done()->create();

        grantAccess()->postJson("/downloads/{$download->id}/cancel")
            ->assertOk()
            ->assertJson(['status' => 'done']);

        expect($download->fresh()->cancel_requested)->toBeFalse();
    });

    it('returns 404 for an unknown download', function () {
        grantAccess()->postJson('/downloads/'.Str::ulid().'/cancel')->assertNotFound();
        grantAccess()->postJson('/downloads/not-an-id/cancel')->assertNotFound();
    });

    it('requires access', function () {
        $download = Download::factory()->running()->create();

        $this->postJson("/downloads/{$download->id}/cancel")->assertUnauthorized();
        expect($download->fresh()->cancel_requested)->toBeFalse();
    });
});

describe('file', function () {
    it('serves the file as an attachment with a utf-8 name', function () {
        $this->freezeTime();
        $download = Download::factory()->done()->create(['file_name' => 'Fête à l\'été.mp4']);
        File::put($download->absolutePath(), 'video-content');

        $response = grantAccess()->get("/downloads/{$download->id}/file")->assertOk();

        expect($response->headers->get('Content-Disposition'))
            ->toContain('attachment')
            ->toContain("filename*=utf-8''F%C3%AAte%20%C3%A0%20l%27%C3%A9t%C3%A9.mp4")
            ->and($response->baseResponse->getFile()->getContent())->toBe('video-content')
            ->and($download->fresh())->served_at->timestamp->toBe(now()->timestamp)->file_path->not->toBeNull()
            ->and($download->fileExists())->toBeTrue();
    });

    it('deletes an ephemeral file after sending it', function () {
        $download = Download::factory()->done()->create(['ephemeral' => true]);
        $path = $download->absolutePath();
        File::put($path, 'x');

        grantAccess()->get("/downloads/{$download->id}/file")->assertOk()->sendContent();

        expect(File::exists($path))->toBeFalse()
            ->and($download->fresh())->status->toBe(DownloadStatus::Done)
            ->file_path->toBeNull()
            ->served_at->not->toBeNull();

        grantAccess()->getJson("/downloads/{$download->id}/file")->assertGone();
    });

    it('returns 410 when there is no file', function (Download $download) {

        grantAccess()->getJson("/downloads/{$download->id}/file")
            ->assertGone()
            ->assertJsonPath('message', __('ytd.errors.expired'));
    })->with([
        'missing file' => fn () => Download::factory()->done()->create(),
        'running' => fn () => Download::factory()->running()->create(),
        'failed' => fn () => Download::factory()->failed()->create(),
    ]);

    it('requires access', function () {
        $download = Download::factory()->done()->create();
        File::put($download->absolutePath(), 'x');

        $this->get("/downloads/{$download->id}/file")->assertRedirect(route('login'));
    });
});
