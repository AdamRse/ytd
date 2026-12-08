<?php

declare(strict_types=1);

use App\Http\Requests\DownloadOptionsRequest;
use App\Services\YtDlp\ProbeResult;
use App\Services\YtDlp\ProbeStore;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Fakes\FakeYtDlp;

// Route de test : valide la requête isolément (endpoint réel testé dans Http/DownloadControllerTest).
beforeEach(function () {
    Route::post('/_test/download-options', fn (DownloadOptionsRequest $request) => [
        'options' => $request->canonicalOptions(),
        'extractor' => $request->probe()?->extractor,
    ]);
});

function probeToken(string $fixture = 'youtube'): string
{
    return app(ProbeStore::class)->put(ProbeResult::fromArray(FakeYtDlp::fixture($fixture)));
}

it('accepts valid youtube options and returns them canonical', function (array $options, array $expected) {
    $this->postJson('/_test/download-options', ['token' => probeToken(), 'options' => $options])
        ->assertOk()
        ->assertExactJson(['options' => $expected, 'extractor' => 'Youtube']);
})->with([
    'video defaults' => [['mode' => 'video'], ['container' => 'mp4', 'height' => 'best', 'mode' => 'video']],
    'video probe height' => [['mode' => 'video', 'height' => 720, 'container' => 'webm'], ['container' => 'webm', 'height' => 720, 'mode' => 'video']],
    'video best' => [['mode' => 'video', 'height' => 'best'], ['container' => 'mp4', 'height' => 'best', 'mode' => 'video']],
    'audio' => [['mode' => 'audio', 'audio_format' => 'opus', 'audio_quality' => '128'], ['audio_format' => 'opus', 'audio_quality' => '128', 'mode' => 'audio']],
    'audio flac' => [['mode' => 'audio', 'audio_format' => 'flac', 'audio_quality' => 'best'], ['audio_format' => 'flac', 'mode' => 'audio']],
]);

it('rejects invalid youtube options', function (array $options, string $field) {
    $this->postJson('/_test/download-options', ['token' => probeToken(), 'options' => $options])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing mode' => [['height' => 720], 'options.mode'],
    'unknown mode' => [['mode' => 'gif'], 'options.mode'],
    'height not in probe' => [['mode' => 'video', 'height' => 4320], 'options.height'],
    'storyboard height' => [['mode' => 'video', 'height' => 90], 'options.height'],
    'unknown container' => [['mode' => 'video', 'container' => 'avi'], 'options.container'],
    'unknown audio format' => [['mode' => 'audio', 'audio_format' => 'aac'], 'options.audio_format'],
    'unknown audio quality' => [['mode' => 'audio', 'audio_quality' => '64'], 'options.audio_quality'],
]);

it('ignores fields of the other mode', function (array $options, array $expected) {
    $this->postJson('/_test/download-options', ['token' => probeToken(), 'options' => $options])
        ->assertOk()
        ->assertJsonPath('options', $expected);
})->with([
    'audio with invalid video fields' => [['mode' => 'audio', 'height' => 4320, 'container' => 'avi'], ['audio_format' => 'mp3', 'audio_quality' => 'best', 'mode' => 'audio']],
    'video with invalid audio fields' => [['mode' => 'video', 'audio_format' => 'aac', 'audio_quality' => '64'], ['container' => 'mp4', 'height' => 'best', 'mode' => 'video']],
]);

it('requires options for youtube', function () {
    $this->postJson('/_test/download-options', ['token' => probeToken()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('options');
});

it('ignores options outside youtube', function () {
    $this->postJson('/_test/download-options', ['token' => probeToken('instagram'), 'options' => ['mode' => 'gif']])
        ->assertOk()
        ->assertExactJson(['options' => [], 'extractor' => 'Instagram']);

    $this->postJson('/_test/download-options', ['token' => probeToken('instagram')])
        ->assertOk()
        ->assertJsonPath('options', []);
});

it('rejects a missing or malformed token', function (array $payload) {
    $this->postJson('/_test/download-options', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('token');
})->with([
    'missing' => [['options' => ['mode' => 'video']]],
    'not an ulid' => [['token' => 'abc', 'options' => ['mode' => 'video']]],
]);

it('rejects an unknown or expired token with a french message', function () {
    $this->postJson('/_test/download-options', ['token' => (string) Str::ulid(), 'options' => ['mode' => 'video']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['token' => __('ytd.errors.probe_expired')]);
});

it('uses french attribute names in messages', function () {
    $this->postJson('/_test/download-options', ['token' => probeToken(), 'options' => ['mode' => 'video', 'container' => 'avi']])
        ->assertJsonValidationErrors(['options.container' => 'format vidéo']);
});
