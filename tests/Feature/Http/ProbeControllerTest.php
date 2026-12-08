<?php

declare(strict_types=1);

use App\Services\YtDlp\ProbeStore;
use App\Services\YtDlp\YtDlpContract;
use Tests\Fakes\FakeYtDlp;

beforeEach(function () {
    $this->fake = FakeYtDlp::withFixture('youtube');
    app()->instance(YtDlpContract::class, $this->fake);
});

it('probes a url and returns a token with the video details', function () {
    $response = grantAccess()->postJson('/probe', ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'])
        ->assertOk()
        ->assertJson([
            'title' => 'Vidéo de test',
            'thumbnail' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/maxresdefault.jpg',
            'duration' => 212,
            'isYoutube' => true,
            'heights' => [1080, 720, 360, 144],
        ]);

    expect(app(ProbeStore::class)->get($response->json('token'))?->id)->toBe('dQw4w9WgXcQ');
});

it('normalizes a bare youtube id before probing', function () {
    grantAccess()->postJson('/probe', ['url' => '  dQw4w9WgXcQ '])->assertOk();

    expect($this->fake->probedUrls)->toBe(['https://www.youtube.com/watch?v=dQw4w9WgXcQ']);
});

it('returns non-youtube details', function () {
    app()->instance(YtDlpContract::class, FakeYtDlp::withFixture('instagram'));

    grantAccess()->postJson('/probe', ['url' => 'https://www.instagram.com/reel/C1a2b3c4d5e/'])
        ->assertOk()
        ->assertJson(['isYoutube' => false, 'heights' => [1280, 852]]);
});

it('rejects invalid input', function (mixed $url, string $message) {
    grantAccess()->postJson('/probe', ['url' => $url])
        ->assertUnprocessable()
        ->assertJsonPath('message', $message)
        ->assertJsonValidationErrors('url');

    expect($this->fake->probedUrls)->toBe([]);
})->with([
    'missing' => ['', 'Le champ lien est obligatoire.'],
    'not a url' => ['pas un lien', 'Lien invalide : collez l\'adresse d\'une vidéo ou un identifiant YouTube.'],
    'ftp' => ['ftp://example.com/v', 'Lien invalide : collez l\'adresse d\'une vidéo ou un identifiant YouTube.'],
    'playlist' => ['https://www.youtube.com/playlist?list=PL123', 'Les playlists ne sont pas prises en charge.'],
]);

it('rejects a too long url', function () {
    grantAccess()->postJson('/probe', ['url' => 'https://e.com/'.str_repeat('a', 2048)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('url');
});

it('returns the yt-dlp error as a french message', function () {
    app()->instance(YtDlpContract::class, FakeYtDlp::failing(__('ytd.errors.private')));

    grantAccess()->postJson('/probe', ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'])
        ->assertUnprocessable()
        ->assertJsonPath('message', __('ytd.errors.private'))
        ->assertJsonPath('errors.url.0', __('ytd.errors.private'));
});

it('requires access', function () {
    $this->postJson('/probe', ['url' => 'dQw4w9WgXcQ'])->assertUnauthorized();

    expect($this->fake->probedUrls)->toBe([]);
});
