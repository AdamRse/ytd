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

it('estimates sizes from filesize then filesize_approx', function () {
    $estimates = ProbeResult::fromArray(FakeYtDlp::fixture('youtube'))->estimates;

    expect($estimates['140'])->toBe(3433514)
        ->and($estimates['251'])->toBe(3500000)
        ->and($estimates['248'])->toBe(52000000)
        ->and($estimates['137'])->toBeNull()
        ->and($estimates)->toHaveCount(11);
});

it('maps a non-youtube probe', function () {
    $result = ProbeResult::fromArray(FakeYtDlp::fixture('instagram'));

    expect($result->extractor)->toBe('Instagram')
        ->and($result->isYoutube)->toBeFalse()
        ->and($result->duration)->toBe(15)
        // format sans vcodec mais avec hauteur : considéré comme vidéo
        ->and($result->heights)->toBe([1280, 852])
        ->and($result->estimates)->toBe(['dash-audio' => 250000, 'dash-480' => null, '8' => null]);
});

it('tolerates missing fields', function () {
    $result = ProbeResult::fromArray(['id' => 'x']);

    expect($result->title)->toBe('')
        ->and($result->thumbnail)->toBeNull()
        ->and($result->duration)->toBeNull()
        ->and($result->isYoutube)->toBeFalse()
        ->and($result->heights)->toBe([])
        ->and($result->estimates)->toBe([]);
});
