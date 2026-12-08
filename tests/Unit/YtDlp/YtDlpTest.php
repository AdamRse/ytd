<?php

declare(strict_types=1);

use App\Services\YtDlp\ProbeResult;
use App\Services\YtDlp\YtDlp;
use App\Services\YtDlp\YtDlpContract;
use App\Services\YtDlp\YtDlpException;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeoutException;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\Fakes\FakeYtDlp;

beforeEach(function () {
    config(['ytd.ytdlp_bin' => '/opt/test/yt-dlp']);
});

it('is bound in the container', function () {
    expect(app(YtDlpContract::class))->toBeInstanceOf(YtDlp::class);
});

it('probes with the expected argv and timeout', function () {
    Process::fake(['*' => Process::result(json_encode(FakeYtDlp::fixture('youtube')))]);

    $result = app(YtDlpContract::class)->probe('https://www.youtube.com/watch?v=dQw4w9WgXcQ');

    expect($result)->toBeInstanceOf(ProbeResult::class)
        ->and($result->id)->toBe('dQw4w9WgXcQ');

    Process::assertRan(fn (PendingProcess $process) => $process->command === [
        '/opt/test/yt-dlp', '-J', '--no-playlist', '--no-warnings', '--', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    ] && $process->timeout === YtDlp::PROBE_TIMEOUT);
});

it('passes a url starting with a dash after --', function () {
    Process::fake(['*' => Process::result(json_encode(FakeYtDlp::fixture('youtube')))]);

    app(YtDlpContract::class)->probe('--exec=evil');

    Process::assertRan(fn (PendingProcess $process) => array_slice($process->command, -2) === ['--', '--exec=evil']);
});

it('maps a failure to a french message and logs stderr', function () {
    Log::spy();
    Process::fake(['*' => Process::result(errorOutput: 'ERROR: [youtube] abc: Private video', exitCode: 1)]);

    expect(fn () => app(YtDlpContract::class)->probe('https://www.youtube.com/watch?v=abcdefghijk'))
        ->toThrow(YtDlpException::class, __('ytd.errors.private'));

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => str_contains($context['stderr'], 'ERROR: [youtube] abc: Private video')
        && $context['exit_code'] === 1);
});

it('rejects playlists', function () {
    Process::fake(['*' => Process::result(json_encode(['_type' => 'playlist', 'id' => 'PL1', 'entries' => []]))]);

    expect(fn () => app(YtDlpContract::class)->probe('https://example.com/playlist'))
        ->toThrow(YtDlpException::class, __('ytd.errors.playlist'));
});

it('fails on invalid json', function () {
    Process::fake(['*' => Process::result('not json')]);

    expect(fn () => app(YtDlpContract::class)->probe('https://example.com/v'))
        ->toThrow(YtDlpException::class, __('ytd.errors.unknown'));
});

it('maps a timeout', function () {
    Process::fake(['*' => function () {
        throw new ProcessTimedOutException(
            new SymfonyTimeoutException(new SymfonyProcess(['yt-dlp']), SymfonyTimeoutException::TYPE_GENERAL),
            new FakeProcessResult,
        );
    }]);

    expect(fn () => app(YtDlpContract::class)->probe('https://example.com/v'))
        ->toThrow(YtDlpException::class, __('ytd.errors.timeout'));
});

it('provides a fake honoring the contract', function () {
    $fake = FakeYtDlp::withFixture('instagram');

    expect($fake->probe('https://www.instagram.com/reel/x/')->extractor)->toBe('Instagram')
        ->and($fake->probedUrls)->toBe(['https://www.instagram.com/reel/x/'])
        ->and(fn () => FakeYtDlp::failing('boom')->probe('u'))->toThrow(YtDlpException::class, 'boom');
});
