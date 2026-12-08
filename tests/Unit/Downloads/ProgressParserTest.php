<?php

declare(strict_types=1);

use App\Services\Downloads\Progress\FileReady;
use App\Services\Downloads\Progress\Processing;
use App\Services\Downloads\Progress\Progress;
use App\Services\Downloads\ProgressParser;

it('parses progress lines', function (string $line, ?float $percent, ?int $speed, ?int $eta) {
    expect((new ProgressParser)->parse($line))->toEqual(new Progress($percent, $speed, $eta));
})->with([
    'complete' => ['YTDP 512 1024 NA 2048.7 3', 50.0, 2049, 3],
    'estimate only' => ['YTDP 250 NA 1000.0 100 7', 25.0, 100, 7],
    'total preferred over estimate' => ['YTDP 250 500 1000 NA NA', 50.0, null, null],
    'rounded to one decimal' => ['YTDP 1 3 NA NA NA', 33.3, null, null],
    'unknown size' => ['YTDP 512 NA NA 100 NA', null, 100, null],
    'zero total' => ['YTDP 512 0 NA NA NA', null, null, null],
    'clamped' => ['YTDP 1100 1000 NA NA NA', 100.0, null, null],
    'python none' => ['YTDP 10 None None None None', null, null, null],
    'missing fields' => ['YTDP 10', null, null, null],
    'trailing whitespace' => ["YTDP 1 2 NA 5 6\r", 50.0, 5, 6],
]);

it('detects post-processing', function (string $line) {
    expect((new ProgressParser)->parse($line))->toBeInstanceOf(Processing::class);
})->with([
    '[Merger] Merging formats into "/d/x.mp4"',
    '[ExtractAudio] Destination: /d/x.mp3',
]);

it('parses the final file path', function () {
    expect((new ProgressParser)->parse('YTDF /data/downloads/01J.mp4'))->toEqual(new FileReady('/data/downloads/01J.mp4'));
});

it('ignores other lines', function (string $line) {
    expect((new ProgressParser)->parse($line))->toBeNull();
})->with([
    '[youtube] dQw4w9WgXcQ: Downloading webpage',
    '[download] Destination: /d/x.f137.mp4',
    'YTDF ',
    '',
    'xYTDP 1 2 3 4 5',
]);
