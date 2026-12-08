<?php

declare(strict_types=1);

use App\Services\YtDlp\ErrorMapper;

it('maps yt-dlp stderr to an error key', function (string $stderr, string $key) {
    expect((new ErrorMapper)->key($stderr))->toBe($key);
})->with([
    ['ERROR: [generic] Unsupported URL: https://example.com/', 'unsupported'],
    ['ERROR: [youtube] abc: Private video. Sign in if you\'ve been granted access to this video', 'private'],
    ['ERROR: [youtube] abc: Video unavailable', 'unavailable'],
    ['ERROR: [youtube] abc: Video unavailable. This video has been removed by the uploader', 'unavailable'],
    ['ERROR: [youtube] abc: Video unavailable. This video is no longer available because the YouTube account associated with this video has been terminated.', 'unavailable'],
    ['ERROR: unable to download video data: HTTP Error 404: Not Found', 'unavailable'],
    ['ERROR: [youtube] abc: Sign in to confirm your age. This video may be inappropriate for some users.', 'login_required'],
    ['ERROR: [instagram] xyz: Requested content is not available, rate-limit reached or login required.', 'login_required'],
    ['ERROR: [youtube] abc: Sign in to confirm you’re not a bot. Use --cookies-from-browser or --cookies for the authentication.', 'bot'],
    ['ERROR: [youtube] abc: Sign in to confirm you\'re not a bot.', 'bot'],
    ['ERROR: [youtube] abc: The uploader has not made this video available in your country', 'geo'],
    ['ERROR: [youtube] abc: Video unavailable. This video is not available in your country', 'geo'],
    ['ERROR: [youtube] abc: Join this channel to get access to members-only content like this video', 'members_only'],
    ['ERROR: [youtube] abc: This video requires payment to watch.', 'paid'],
    ['ERROR: [youtube] abc: Premieres in 2 hours', 'premiere'],
    ['ERROR: [youtube] abc: This live event will begin in 3 hours.', 'live_not_started'],
    ['ERROR: [generic] Unable to download webpage: <urlopen error [Errno -2] Name or service not known>', 'network'],
    ['ERROR: [youtube] abc: Unable to download API page: The read operation timed out', 'network'],
    ['ERROR: something completely new', 'unknown'],
    ['', 'unknown'],
]);

it('returns the french message for the key', function () {
    $mapper = new ErrorMapper;

    expect($mapper->message('ERROR: Private video'))->toBe('Cette vidéo est privée.')
        ->and($mapper->message('ERROR: ???'))->toBe(__('ytd.errors.unknown'));
});

it('has a translation for every key', function (string $key) {
    expect(__('ytd.errors.'.$key))->not->toBe('ytd.errors.'.$key);
})->with([
    'unsupported', 'private', 'unavailable', 'login_required', 'bot', 'geo', 'members_only',
    'paid', 'premiere', 'live_not_started', 'network', 'timeout', 'playlist', 'unknown',
]);
