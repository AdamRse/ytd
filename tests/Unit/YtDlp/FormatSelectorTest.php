<?php

declare(strict_types=1);

use App\Services\YtDlp\DownloadOptions;
use App\Services\YtDlp\FormatSelector;
use App\Services\YtDlp\ProbeResult;
use Tests\Fakes\FakeYtDlp;

// Arguments communs attendus pour /dl/01ABC avec file_max = 2048 Mo.
function commonArgs(): array
{
    return [
        '--no-playlist', '--newline', '--no-colors', '--no-mtime',
        '-o', '/dl/01ABC.%(ext)s',
        '--max-filesize', '2048M',
        '--progress-template', 'download:YTDP %(progress.downloaded_bytes)s %(progress.total_bytes)s %(progress.total_bytes_estimate)s %(progress.speed)s %(progress.eta)s',
        '--print', 'after_move:YTDF %(filepath)s',
        '--no-quiet',
    ];
}

function selectorArgs(string $fixture, array $input): array
{
    $probe = ProbeResult::fromArray(FakeYtDlp::fixture($fixture));

    return (new FormatSelector(2048))->args($probe, DownloadOptions::canonical($probe, $input), '/dl/01ABC');
}

it('builds youtube video args', function (array $input, array $expected) {
    expect(selectorArgs('youtube', $input))->toBe([...commonArgs(), ...$expected]);
})->with([
    'mp4 best' => [['mode' => 'video'], ['-f', 'bv*+ba/b', '--merge-output-format', 'mp4', '-S', 'res,vcodec:h264,acodec:m4a']],
    'mp4 720' => [['mode' => 'video', 'height' => '720'], ['-f', 'bv*[height<=720]+ba/b[height<=720]', '--merge-output-format', 'mp4', '-S', 'res,vcodec:h264,acodec:m4a']],
    'webm best' => [['mode' => 'video', 'container' => 'webm'], ['-f', 'bv*+ba/b', '--merge-output-format', 'webm', '-S', 'res,vcodec:vp9,acodec:opus']],
    'webm 360' => [['mode' => 'video', 'container' => 'webm', 'height' => 360], ['-f', 'bv*[height<=360]+ba/b[height<=360]', '--merge-output-format', 'webm', '-S', 'res,vcodec:vp9,acodec:opus']],
    'mkv best' => [['mode' => 'video', 'container' => 'mkv'], ['-f', 'bv*+ba/b', '--merge-output-format', 'mkv']],
    'mkv 1080' => [['mode' => 'video', 'container' => 'mkv', 'height' => 1080], ['-f', 'bv*[height<=1080]+ba/b[height<=1080]', '--merge-output-format', 'mkv']],
]);

it('builds youtube audio args', function (array $input, array $expected) {
    expect(selectorArgs('youtube', $input))->toBe([...commonArgs(), ...$expected]);
})->with([
    'mp3 best' => [['mode' => 'audio'], ['-f', 'ba', '-x', '--audio-format', 'mp3', '--audio-quality', '0']],
    'mp3 320' => [['mode' => 'audio', 'audio_quality' => '320'], ['-f', 'ba', '-x', '--audio-format', 'mp3', '--audio-quality', '320K']],
    'mp3 128' => [['mode' => 'audio', 'audio_quality' => '128'], ['-f', 'ba', '-x', '--audio-format', 'mp3', '--audio-quality', '128K']],
    'm4a best (native)' => [['mode' => 'audio', 'audio_format' => 'm4a'], ['-f', 'ba[ext=m4a]/ba', '-x', '--audio-format', 'm4a', '--audio-quality', '0']],
    'm4a 192' => [['mode' => 'audio', 'audio_format' => 'm4a', 'audio_quality' => '192'], ['-f', 'ba', '-x', '--audio-format', 'm4a', '--audio-quality', '192K']],
    'opus best (native)' => [['mode' => 'audio', 'audio_format' => 'opus'], ['-f', 'ba[acodec=opus]/ba', '-x', '--audio-format', 'opus', '--audio-quality', '0']],
    'opus 128' => [['mode' => 'audio', 'audio_format' => 'opus', 'audio_quality' => '128'], ['-f', 'ba', '-x', '--audio-format', 'opus', '--audio-quality', '128K']],
    'flac' => [['mode' => 'audio', 'audio_format' => 'flac', 'audio_quality' => '320'], ['-f', 'ba', '-x', '--audio-format', 'flac']],
    'wav' => [['mode' => 'audio', 'audio_format' => 'wav'], ['-f', 'ba', '-x', '--audio-format', 'wav']],
]);

it('uses yt-dlp default format outside youtube', function () {
    expect(selectorArgs('instagram', ['mode' => 'audio', 'audio_format' => 'mp3']))->toBe(commonArgs());
});

it('never re-encodes video', function () {
    $all = selectorArgs('youtube', ['mode' => 'video', 'container' => 'webm']);

    expect($all)->not->toContain('--recode-video');
});

it('reads the max file size from config', function () {
    config(['ytd.file_max_mb' => 512]);
    $probe = ProbeResult::fromArray(FakeYtDlp::fixture('youtube'));

    $args = app(FormatSelector::class)->args($probe, [], '/dl/x');

    expect($args[array_search('--max-filesize', $args, true) + 1])->toBe('512M');
});
