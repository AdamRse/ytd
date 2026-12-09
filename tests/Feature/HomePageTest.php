<?php

declare(strict_types=1);

use App\Services\YtDlp\DownloadOptions;

beforeEach(fn () => $this->withoutVite());

it('redirects to the login page without an authorized session', function () {
    $this->get('/')->assertRedirect('/login');
});

it('renders the home page with its JS hooks', function () {
    $response = grantAccess()->get('/')->assertOk();

    $response->assertSee('data-page="home"', false)
        ->assertSee('data-home', false)
        ->assertSee('data-probe-url="'.route('probe').'"', false)
        ->assertSee('data-downloads-url="'.route('downloads.store').'"', false)
        ->assertSee(__('ytd.home.url_label'))
        ->assertSee(__('ytd.home.analyze'))
        ->assertSee(__('ytd.auth.logout'));

    foreach ([
        'data-url-form', 'data-url-input', 'data-url-error', 'data-probe-button',
        'data-preview-thumbnail', 'data-preview-title', 'data-preview-duration',
        'data-options-form', 'data-youtube-options', 'data-height-select', 'data-audio-format-select',
        'data-audio-quality-field', 'data-default-format', 'data-start-error', 'data-start-button',
        'data-progress-title', 'data-progress-bar', 'data-progress-fill', 'data-progress-status',
        'data-progress-details', 'data-cancel-button', 'data-done-file', 'data-download-link',
        'data-new-button', 'data-error-message', 'data-retry-button',
        'data-mode-fields="video"', 'data-mode-fields="audio"', 'data-lossless="flac wav"',
        'data-cancel-error', 'data-focus="input"', 'data-focus="probing"', 'data-focus="preview"',
        'data-focus="progress"', 'data-focus="done"', 'data-focus="error"',
        'aria-describedby="done-file"', 'aria-describedby="error-message"',
    ] as $hook) {
        $response->assertSee($hook, false);
    }
});

it('renders one section per state', function () {
    $html = grantAccess()->get('/')->getContent();

    preg_match_all('/data-states="([^"]+)"/', $html, $matches);

    expect(implode(' ', $matches[1]))->toContain('input', 'probing', 'preview', 'progress', 'done', 'error');
});

it('exposes the translated JS labels', function () {
    $html = grantAccess()->get('/')->getContent();

    preg_match('/data-labels="([^"]+)"/', $html, $match);
    $labels = json_decode(html_entity_decode($match[1]), true);

    expect($labels)->toBe(__('ytd.home.js'))
        ->and($labels['status'])->toHaveKeys(['queued', 'running', 'processing', 'done', 'failed', 'cancelled']);
});

it('lists every allowed option value', function () {
    $response = grantAccess()->get('/');

    foreach ([...DownloadOptions::MODES, ...DownloadOptions::CONTAINERS, ...DownloadOptions::AUDIO_FORMATS, ...DownloadOptions::AUDIO_QUALITIES] as $value) {
        $response->assertSee('value="'.$value.'"', false);
    }

    $response->assertSee(__('ytd.home.kbps', ['value' => 320]));
});

it('has accessible progress markup', function () {
    grantAccess()->get('/')
        ->assertSee('role="progressbar"', false)
        ->assertSee('aria-valuemin="0"', false)
        ->assertSee('aria-live="polite"', false)
        ->assertSee('<label for="url"', false);
});

it('contains no inline JavaScript', function () {
    $html = grantAccess()->get('/')->getContent();

    expect($html)->not->toMatch('/<script(?![^>]*\bsrc=)[^>]*>/i')
        ->and($html)->not->toMatch('/\son[a-z]+\s*=/i')
        ->and($html)->not->toContain('javascript:');
});
