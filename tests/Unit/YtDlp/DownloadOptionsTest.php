<?php

declare(strict_types=1);

use App\Services\YtDlp\DownloadOptions;
use App\Services\YtDlp\ProbeResult;
use Tests\Fakes\FakeYtDlp;

it('canonicalizes youtube options', function (array $input, array $expected) {
    $probe = ProbeResult::fromArray(FakeYtDlp::fixture('youtube'));

    expect(DownloadOptions::canonical($probe, $input))->toBe($expected);
})->with([
    'video defaults' => [['mode' => 'video'], ['container' => 'mp4', 'height' => 'best', 'mode' => 'video']],
    'video height as string' => [['mode' => 'video', 'height' => '720', 'container' => 'mkv'], ['container' => 'mkv', 'height' => 720, 'mode' => 'video']],
    'video height as int' => [['mode' => 'video', 'height' => 720], ['container' => 'mp4', 'height' => 720, 'mode' => 'video']],
    'video nulls' => [['mode' => 'video', 'height' => null, 'container' => null], ['container' => 'mp4', 'height' => 'best', 'mode' => 'video']],
    'video drops audio keys' => [['mode' => 'video', 'container' => 'webm', 'audio_format' => 'flac', 'audio_quality' => '128'], ['container' => 'webm', 'height' => 'best', 'mode' => 'video']],
    'audio defaults' => [['mode' => 'audio'], ['audio_format' => 'mp3', 'audio_quality' => 'best', 'mode' => 'audio']],
    'audio with quality' => [['mode' => 'audio', 'audio_format' => 'opus', 'audio_quality' => '192'], ['audio_format' => 'opus', 'audio_quality' => '192', 'mode' => 'audio']],
    'audio drops video keys' => [['mode' => 'audio', 'height' => 720, 'container' => 'mkv', 'audio_format' => 'm4a'], ['audio_format' => 'm4a', 'audio_quality' => 'best', 'mode' => 'audio']],
    'flac ignores quality' => [['mode' => 'audio', 'audio_format' => 'flac', 'audio_quality' => '320'], ['audio_format' => 'flac', 'mode' => 'audio']],
    'wav ignores quality' => [['mode' => 'audio', 'audio_format' => 'wav'], ['audio_format' => 'wav', 'mode' => 'audio']],
]);

it('produces the same canonical form regardless of key order', function () {
    $probe = ProbeResult::fromArray(FakeYtDlp::fixture('youtube'));

    expect(DownloadOptions::canonical($probe, ['container' => 'mkv', 'height' => '720', 'mode' => 'video']))
        ->toBe(DownloadOptions::canonical($probe, ['mode' => 'video', 'height' => 720, 'container' => 'mkv']));
});

it('returns no options outside youtube', function () {
    $probe = ProbeResult::fromArray(FakeYtDlp::fixture('instagram'));

    expect(DownloadOptions::canonical($probe, ['mode' => 'audio', 'audio_format' => 'mp3']))->toBe([]);
});
