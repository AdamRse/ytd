<?php

declare(strict_types=1);

use App\Services\YtDlp\YtDlpContract;
use App\Services\YtDlp\YtDlpVersion;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\Fakes\FakeYtDlp;

beforeEach(function () {
    $this->fake = FakeYtDlp::withFixture();
    app()->instance(YtDlpContract::class, $this->fake);
});

function updateEvent(): ?Event
{
    return collect(app(Schedule::class)->events())
        ->first(fn (Event $e) => str_contains((string) $e->command, 'ytd:update-ytdlp'));
}

it('updates yt-dlp, logs both versions and clears the cached version', function () {
    Log::spy();
    Cache::put(YtDlpVersion::CACHE_KEY, '2026.01.01');
    $this->fake->updatedVersion = '2026.12.07';

    $this->artisan('ytd:update-ytdlp')
        ->expectsOutput(__('ytd.update_command.updated', ['before' => '2026.01.01', 'after' => '2026.12.07']))
        ->assertSuccessful();

    expect($this->fake->updateCalls)->toBe(1)
        ->and(Cache::has(YtDlpVersion::CACHE_KEY))->toBeFalse();
    Log::shouldHaveReceived('info')->with('yt-dlp update', ['before' => '2026.01.01', 'after' => '2026.12.07']);
});

it('reports when yt-dlp is already up to date', function () {
    $this->artisan('ytd:update-ytdlp')
        ->expectsOutput(__('ytd.update_command.up_to_date', ['version' => '2026.01.01']))
        ->assertSuccessful();
});

it('fails with a message when the update fails', function () {
    Cache::put(YtDlpVersion::CACHE_KEY, '2026.01.01');
    $this->fake->updateFails = true;

    $this->artisan('ytd:update-ytdlp')
        ->expectsOutput(__('ytd.update_command.failed'))
        ->assertFailed();

    expect(Cache::has(YtDlpVersion::CACHE_KEY))->toBeFalse();
});

it('is scheduled daily at 04:00 Paris time without overlapping', function () {
    $event = updateEvent();

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 4 * * *')
        ->and($event->timezone)->toBe('Europe/Paris')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('runs on schedule only when auto-update is enabled', function (bool $enabled) {
    config(['ytd.ytdlp_auto_update' => $enabled]);

    expect(updateEvent()->filtersPass(app()))->toBe($enabled);
})->with([true, false]);
