<?php

declare(strict_types=1);

use App\Services\YtDlp\ProbeResult;
use Tests\Fakes\FakeYtDlp;

it('maps a youtube probe', function () {
    $result = ProbeResult::fromArray(FakeYtDlp::fixture('youtube'));

    expect($result->extractor)->toBe('Youtube')
        ->and($result->id)->toBe('dQw4w9WgXcQ')
        ->and($result->title)->toBe('Vidéo de test')
        ->and($result->thumbnail)->toBe('https://i.ytimg.com/vi/dQw4w9WgXcQ/maxresdefault.jpg')
        ->and($result->duration)->toBe(212)
        ->and($result->webpageUrl)->toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ')
        ->and($result->isYoutube)->toBeTrue()
        // storyboard (90) et pistes audio exclus, doublons fusionnés
        ->and($result->heights)->toBe([1080, 720, 360, 144]);
});

it('maps formats with sizes from filesize then filesize_approx', function () {
    $formats = collect(ProbeResult::fromArray(FakeYtDlp::fixture('youtube'))->formats)->keyBy('id');

    expect($formats)->toHaveCount(11)
        ->and($formats['140'])->toBe(['id' => '140', 'height' => null, 'video' => false, 'audio' => true, 'size' => 3433514])
        ->and($formats['251']['size'])->toBe(3500000)
        ->and($formats['248'])->toBe(['id' => '248', 'height' => 1080, 'video' => true, 'audio' => false, 'size' => 52000000])
        ->and($formats['18'])->toBe(['id' => '18', 'height' => 360, 'video' => true, 'audio' => true, 'size' => 9800000])
        ->and($formats['137']['size'])->toBeNull()
        // storyboard : ni vidéo ni audio
        ->and($formats['sb0'])->toMatchArray(['video' => false, 'audio' => false]);
});

it('maps a non-youtube probe', function () {
    $result = ProbeResult::fromArray(FakeYtDlp::fixture('instagram'));

    expect($result->extractor)->toBe('Instagram')
        ->and($result->isYoutube)->toBeFalse()
        ->and($result->duration)->toBe(15)
        // format sans vcodec mais avec hauteur : considéré comme vidéo
        ->and($result->heights)->toBe([1280, 852])
        ->and($result->formats)->toBe([
            ['id' => 'dash-audio', 'height' => null, 'video' => false, 'audio' => true, 'size' => 250000],
            ['id' => 'dash-480', 'height' => 852, 'video' => true, 'audio' => false, 'size' => null],
            ['id' => '8', 'height' => 1280, 'video' => true, 'audio' => true, 'size' => null],
        ]);
});

it('tolerates missing fields', function () {
    $result = ProbeResult::fromArray(['id' => 'x']);

    expect($result->title)->toBe('')
        ->and($result->thumbnail)->toBeNull()
        ->and($result->duration)->toBeNull()
        ->and($result->isYoutube)->toBeFalse()
        ->and($result->heights)->toBe([])
        ->and($result->formats)->toBe([]);
});
