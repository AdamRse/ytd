<?php

declare(strict_types=1);

use App\Services\YtDlp\YtDlpContract;
use App\Services\YtDlp\YtDlpVersion;
use Illuminate\Support\Facades\Cache;
use Tests\Fakes\FakeYtDlp;

beforeEach(function () {
    $this->withoutVite();
    $this->fake = FakeYtDlp::withFixture();
    $this->fake->installedVersion = '2026.12.06';
    app()->instance(YtDlpContract::class, $this->fake);
});

it('shows the yt-dlp version in the footer for a granted session', function () {
    grantAccess()->get('/')
        ->assertOk()
        ->assertSee('data-ytdlp-version="2026.12.06"', false)
        ->assertSee(__('ytd.footer.ytdlp_version', ['version' => '2026.12.06']));
});

it('hides the version on the login page', function () {
    $this->get('/login')
        ->assertOk()
        ->assertDontSee('data-ytdlp-version', false)
        ->assertDontSee('2026.12.06');
});

it('caches the version for one hour', function () {
    grantAccess()->get('/')->assertOk();
    $this->fake->installedVersion = '2026.12.07';

    grantAccess()->get('/')->assertSee('2026.12.06');

    $this->travel(YtDlpVersion::TTL + 1)->seconds();
    grantAccess()->get('/')->assertSee('2026.12.07');
});

it('omits the footer when the version is unknown', function () {
    $this->fake->installedVersion = null;

    grantAccess()->get('/')->assertOk()->assertDontSee('data-ytdlp-version', false);
    expect(Cache::has(YtDlpVersion::CACHE_KEY))->toBeFalse();
});
