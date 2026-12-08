<?php

declare(strict_types=1);

use App\Enums\DownloadStatus;
use App\Models\Download;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    config(['ytd.sse.max_seconds' => 3, 'ytd.sse.interval' => 1, 'ytd.sse.ping_seconds' => 15]);
});

function streamEvents(Download $download): string
{
    return grantAccess()
        ->get('/downloads/'.$download->id.'/events', ['Accept' => 'text/event-stream'])
        ->assertOk()
        ->streamedContent();
}

/**
 * @return list<array{event: string, data: array<string, mixed>}>
 */
function parseEvents(string $stream): array
{
    preg_match_all('/^event: (\w+)\ndata: (.+)$/m', $stream, $matches, PREG_SET_ORDER);

    return array_map(fn (array $m) => ['event' => $m[1], 'data' => json_decode($m[2], true)], $matches);
}

it('sends SSE headers and the retry delay', function () {
    $download = Download::factory()->done()->create();

    $response = grantAccess()->get('/downloads/'.$download->id.'/events', ['Accept' => 'text/event-stream'])->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('text/event-stream')
        ->and($response->headers->get('Cache-Control'))->toContain('no-cache')
        ->and($response->headers->get('X-Accel-Buffering'))->toBe('no')
        ->and($response->streamedContent())->toStartWith("retry: 2000\n\n");
});

it('sends a single done event with the file details and closes', function () {
    $download = Download::factory()->done(size: 4096)->create(['file_name' => 'Ma vidéo.mp4']);

    $events = parseEvents(streamEvents($download));

    expect($events)->toHaveCount(1)
        ->and($events[0]['event'])->toBe('done')
        ->and($events[0]['data'])->toMatchArray([
            'status' => 'done',
            'progress' => 100,
            'downloadUrl' => route('downloads.file', $download),
            'fileName' => 'Ma vidéo.mp4',
            'size' => 4096,
        ]);
    Sleep::assertNeverSlept();
});

it('sends the terminal event named after the status', function (DownloadStatus $status, string $event, ?string $error) {
    $download = Download::factory()->create(['status' => $status, 'error' => $error, 'finished_at' => now()]);

    $events = parseEvents(streamEvents($download));

    expect($events)->toHaveCount(1)
        ->and($events[0]['event'])->toBe($event)
        ->and($events[0]['data'])->toMatchArray(['status' => $event, 'error' => $error])
        ->and($events[0]['data'])->not->toHaveKey('downloadUrl');
})->with([
    'failed' => [DownloadStatus::Failed, 'failed', 'Erreur'],
    'cancelled' => [DownloadStatus::Cancelled, 'cancelled', null],
]);

it('sends progress once for an unchanged row and closes at the cap', function () {
    $download = Download::factory()->running()->create(['speed' => 1000, 'eta' => 30]);

    $events = parseEvents(streamEvents($download));

    expect($events)->toHaveCount(1)
        ->and($events[0])->toBe([
            'event' => 'progress',
            'data' => ['status' => 'running', 'progress' => 42, 'speed' => 1000, 'eta' => 30, 'error' => null],
        ]);
    Sleep::assertSleptTimes(3);
});

it('streams changes until the download finishes', function () {
    $download = Download::factory()->running()->create();
    config(['ytd.sse.max_seconds' => 10]);

    $steps = [
        fn () => $download->update(['progress' => 80.5]),
        fn () => $download->update(['status' => DownloadStatus::Processing, 'progress' => null]),
        fn () => $download->update(['status' => DownloadStatus::Done, 'progress' => 100, 'file_path' => 'a.mp4', 'file_name' => 'a.mp4', 'size' => 1]),
    ];
    Sleep::whenFakingSleep(function () use (&$steps) {
        if ($steps !== []) {
            array_shift($steps)();
        }
    });

    $events = parseEvents(streamEvents($download));

    expect(array_column($events, 'event'))->toBe(['progress', 'progress', 'progress', 'done'])
        ->and(array_column(array_column($events, 'data'), 'progress'))->toBe([42, 80.5, null, 100])
        ->and($events[2]['data']['status'])->toBe('processing');
    Sleep::assertSleptTimes(3);
});

it('sends a ping comment when nothing changes', function () {
    config(['ytd.sse.max_seconds' => 5, 'ytd.sse.ping_seconds' => 2]);
    $download = Download::factory()->running()->create();

    $stream = streamEvents($download);

    expect(substr_count($stream, ": ping\n\n"))->toBe(2)
        ->and(parseEvents($stream))->toHaveCount(1);
});

it('stops when the row disappears', function () {
    $download = Download::factory()->running()->create();
    Sleep::whenFakingSleep(fn () => Download::query()->whereKey($download->id)->delete());

    expect(parseEvents(streamEvents($download)))->toHaveCount(1);
    Sleep::assertSleptTimes(1);
});

it('returns 401 without an authorized session', function () {
    $download = Download::factory()->create();

    $this->get('/downloads/'.$download->id.'/events', ['Accept' => 'text/event-stream'])->assertUnauthorized();
});

it('returns 404 for an unknown download', function () {
    grantAccess()->get('/downloads/01JABCDEFGHJKMNPQRSTVWXYZ0/events')->assertNotFound();
});
