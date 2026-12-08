<?php

declare(strict_types=1);

use App\Services\Downloads\CacheKey;
use App\Services\YtDlp\ProbeResult;
use Tests\Fakes\FakeYtDlp;

function probeWith(string $extractor, string $id): ProbeResult
{
    $json = FakeYtDlp::fixture('youtube');
    $json['extractor_key'] = $extractor;
    $json['id'] = $id;

    return ProbeResult::fromArray($json);
}

it('matches the spec formula', function () {
    $options = ['container' => 'mp4', 'height' => 720, 'mode' => 'video'];

    expect(CacheKey::for(probeWith('Youtube', 'abc'), $options))
        ->toBe(sha1('Youtube:abc:{"container":"mp4","height":720,"mode":"video"}'));
});

it('is stable for identical inputs', function () {
    $options = ['audio_format' => 'mp3', 'audio_quality' => 'best', 'mode' => 'audio'];

    expect(CacheKey::for(probeWith('Youtube', 'abc'), $options))
        ->toBe(CacheKey::for(probeWith('Youtube', 'abc'), $options));
});

it('differs when one component changes', function (string $extractor, string $id, array $options) {
    $base = CacheKey::for(probeWith('Youtube', 'abc'), ['container' => 'mp4', 'height' => 'best', 'mode' => 'video']);

    expect(CacheKey::for(probeWith($extractor, $id), $options))->not->toBe($base);
})->with([
    'extractor' => ['Instagram', 'abc', ['container' => 'mp4', 'height' => 'best', 'mode' => 'video']],
    'source id' => ['Youtube', 'xyz', ['container' => 'mp4', 'height' => 'best', 'mode' => 'video']],
    'height' => ['Youtube', 'abc', ['container' => 'mp4', 'height' => 720, 'mode' => 'video']],
    'container' => ['Youtube', 'abc', ['container' => 'mkv', 'height' => 'best', 'mode' => 'video']],
    'no options' => ['Youtube', 'abc', []],
]);

it('handles empty options for non-youtube sites', function () {
    expect(CacheKey::for(probeWith('Instagram', 'p1'), []))->toBe(sha1('Instagram:p1:[]'));
});
