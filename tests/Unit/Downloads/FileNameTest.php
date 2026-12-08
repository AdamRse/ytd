<?php

declare(strict_types=1);

use App\Services\Downloads\FileName;

it('builds a safe file name', function (string $title, string $ext, string $expected) {
    expect(FileName::for($title, $ext))->toBe($expected);
})->with([
    'plain' => ['Ma vidéo', 'mp4', 'Ma vidéo.mp4'],
    'forbidden characters' => ['AC/DC: "Live" <2024> | a*b?c\\d', 'mp3', 'AC DC Live 2024 a b c d.mp3'],
    'control characters' => ["Titre\twith\nnewline\x00", 'mkv', 'Titre with newline.mkv'],
    'leading and trailing dots' => ['..hidden. ', 'webm', 'hidden.webm'],
    'empty' => ['', 'mp4', 'video.mp4'],
    'only forbidden' => ['///', 'mp4', 'video.mp4'],
    'no extension' => ['Titre', '', 'Titre'],
    'emoji kept' => ['Fête 🎉', 'm4a', 'Fête 🎉.m4a'],
]);

it('truncates long titles', function () {
    $name = FileName::for(str_repeat('é', 200), 'mp4');

    expect(mb_strlen($name))->toBe(FileName::MAX_LENGTH + 4)
        ->and($name)->toEndWith('.mp4');
});
