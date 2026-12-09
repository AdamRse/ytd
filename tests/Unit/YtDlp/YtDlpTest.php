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
use Illuminate\Support\Sleep;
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

describe('download', function () {
    beforeEach(function () {
        Sleep::fake();
        config(['ytd.job_timeout' => 600]);
    });

    it('runs with the expected argv and timeout and streams lines', function () {
        Process::fake(['*' => Process::describe()->output("YTDP 1 2 NA NA NA\nYTDP 2 2 NA NA NA")->output('YTDF /d/x.mp4')->iterations(3)]);
        $lines = [];

        $completed = app(YtDlpContract::class)->download('https://www.youtube.com/watch?v=abc', ['--newline', '-f', 'b'],
            function (string $line) use (&$lines) {
                $lines[] = $line;
            }, fn () => false);

        expect($completed)->toBeTrue()
            ->and($lines)->toBe(['YTDP 1 2 NA NA NA', 'YTDP 2 2 NA NA NA', 'YTDF /d/x.mp4']);

        Process::assertRan(fn (PendingProcess $process) => $process->command === [
            '/opt/test/yt-dlp', '--newline', '-f', 'b', '--', 'https://www.youtube.com/watch?v=abc',
        ] && $process->timeout === 600 - YtDlp::TIMEOUT_MARGIN);
    });

    it('never uses a timeout below the probe timeout', function () {
        config(['ytd.job_timeout' => 10]);
        Process::fake(['*' => Process::describe()->iterations(1)]);

        app(YtDlpContract::class)->download('https://e.com/v', [], fn () => null, fn () => false);

        Process::assertRan(fn (PendingProcess $process) => $process->timeout === YtDlp::PROBE_TIMEOUT);
    });

    it('stops when asked and returns false', function () {
        Process::fake(['*' => Process::describe()->output('line 1')->output('line 2')->iterations(10)]);
        $checks = 0;

        $completed = app(YtDlpContract::class)->download('https://e.com/v', [], fn () => null, function () use (&$checks) {
            return ++$checks === 3;
        });

        expect($completed)->toBeFalse()->and($checks)->toBe(3);
        Sleep::assertSleptTimes(2);
    });

    it('maps a failed download and logs stderr', function () {
        Log::spy();
        Process::fake(['*' => Process::describe()->errorOutput('ERROR: [youtube] abc: Private video')->exitCode(1)->iterations(1)]);

        expect(fn () => app(YtDlpContract::class)->download('https://e.com/v', [], fn () => null, fn () => false))
            ->toThrow(YtDlpException::class, __('ytd.errors.private'));

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => $message === 'yt-dlp download failed'
            && str_contains($context['stderr'], 'Private video'));
    });

    it('falls back to a generic download error', function () {
        Process::fake(['*' => Process::describe()->errorOutput('ERROR: weird')->exitCode(2)->iterations(1)]);

        expect(fn () => app(YtDlpContract::class)->download('https://e.com/v', [], fn () => null, fn () => false))
            ->toThrow(YtDlpException::class, __('ytd.errors.download_failed'));
    });
});

it('reads the version with --version', function () {
    Process::fake(['*' => Process::result("2026.12.06\n")]);

    expect(app(YtDlpContract::class)->version())->toBe('2026.12.06');

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['/opt/test/yt-dlp', '--version']
        && $p->timeout === YtDlp::VERSION_TIMEOUT);
});

it('returns a null version when the binary fails', function (FakeProcessResult $result) {
    Process::fake(['*' => $result]);

    expect(app(YtDlpContract::class)->version())->toBeNull();
})->with([
    'exit code' => fn () => Process::result(errorOutput: 'not found', exitCode: 127),
    'empty output' => fn () => Process::result(''),
]);

it('self-updates with -U and returns the output', function () {
    Process::fake(['*' => Process::result("Updated yt-dlp to stable@2026.12.07\n")]);

    expect(app(YtDlpContract::class)->selfUpdate())->toBe('Updated yt-dlp to stable@2026.12.07');

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['/opt/test/yt-dlp', '-U']
        && $p->timeout === YtDlp::UPDATE_TIMEOUT);
});

it('throws and logs when the self-update fails', function () {
    Log::spy();
    Process::fake(['*' => Process::result('', 'ERROR: Unable to write to /usr/local/bin/yt-dlp', 1)]);

    expect(fn () => app(YtDlpContract::class)->selfUpdate())
        ->toThrow(YtDlpException::class, __('ytd.update_command.failed'));

    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context) => $message === 'yt-dlp update failed'
        && str_contains($context['stderr'], 'Unable to write'));
});
