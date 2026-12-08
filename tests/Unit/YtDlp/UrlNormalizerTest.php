<?php

declare(strict_types=1);

use App\Services\YtDlp\UrlNormalizer;

it('normalizes valid input', function (string $input, string $expected) {
    expect((new UrlNormalizer)->normalize($input))->toBe($expected);
})->with([
    'bare youtube id' => ['dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
    'id with - and _' => ['a-B_c1D2e3F', 'https://www.youtube.com/watch?v=a-B_c1D2e3F'],
    'id with spaces' => ["  dQw4w9WgXcQ\n", 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
    'youtube url' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
    'youtu.be' => ['https://youtu.be/dQw4w9WgXcQ', 'https://youtu.be/dQw4w9WgXcQ'],
    'url trimmed' => ['  https://vimeo.com/123  ', 'https://vimeo.com/123'],
    'http' => ['http://example.com/video', 'http://example.com/video'],
    'uppercase scheme' => ['HTTPS://example.com/v', 'HTTPS://example.com/v'],
    'other site' => ['https://www.instagram.com/reel/C1a2b3c4d5e/', 'https://www.instagram.com/reel/C1a2b3c4d5e/'],
]);

it('rejects invalid input', function (string $input) {
    expect((new UrlNormalizer)->normalize($input))->toBeNull();
})->with([
    'empty' => [''],
    'blank' => ['   '],
    'id too short' => ['dQw4w9WgXc'],
    'id too long' => ['dQw4w9WgXcQQ'],
    'id with invalid char' => ['dQw4w9WgXc!'],
    'plain text' => ['hello world'],
    'no scheme' => ['www.youtube.com/watch?v=dQw4w9WgXcQ'],
    'ftp' => ['ftp://example.com/file'],
    'javascript' => ['javascript:alert(1)'],
    'file' => ['file:///etc/passwd'],
    'no host' => ['https:///path'],
    'inner whitespace' => ['https://example.com/a b'],
    'too long' => ['https://example.com/'.str_repeat('a', 2030)],
]);

it('accepts an url of exactly the max length', function () {
    $url = 'https://example.com/'.str_repeat('a', UrlNormalizer::MAX_LENGTH - 20);

    expect(strlen($url))->toBe(UrlNormalizer::MAX_LENGTH)
        ->and((new UrlNormalizer)->normalize($url))->toBe($url);
});

it('detects youtube playlist-only urls', function (string $url, bool $expected) {
    expect((new UrlNormalizer)->isPlaylistOnly($url))->toBe($expected);
})->with([
    'playlist page' => ['https://www.youtube.com/playlist?list=PL123', true],
    'mobile playlist' => ['https://m.youtube.com/playlist?list=PL123', true],
    'music playlist' => ['https://music.youtube.com/playlist?list=PL123', true],
    'watch without v' => ['https://www.youtube.com/watch?list=PL123', true],
    'watch with v and list' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&list=PL123', false],
    'youtu.be with list' => ['https://youtu.be/dQw4w9WgXcQ?list=PL123', false],
    'plain video' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', false],
    'other site with list' => ['https://example.com/playlist?list=PL123', false],
    'lookalike host' => ['https://notyoutube.com/playlist?list=PL123', false],
]);
