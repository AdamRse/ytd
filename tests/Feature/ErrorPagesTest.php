<?php

declare(strict_types=1);

use App\Enums\DownloadStatus;
use App\Models\Download;
use Illuminate\Support\Facades\Route;

// Pages d'erreur HTTP : gabarit du thème (resources/views/errors/), textes en français.
beforeEach(fn () => $this->withoutVite());

it('renders a themed french 404 page', function () {
    $this->get('/nope')->assertNotFound()
        ->assertSee('data-error-page', false)
        ->assertSee('<title>Page introuvable · YTD</title>', false)
        ->assertSee('404')
        ->assertSee(__('ytd.http_errors.home'))
        ->assertSee('href="'.url('/').'"', false)
        ->assertDontSee('Not Found');
});

it('renders a french page when the session expired (419)', function () {
    // Le contrôle CSRF est désactivé en test : on déclenche directement le 419.
    Route::get('/expired', fn () => abort(419));

    $this->get('/expired')->assertStatus(419)
        ->assertSee('data-error-page', false)
        ->assertSee('Page expirée')
        ->assertDontSee('Page Expired');
});

it('shows the expiry message when the file is gone', function () {
    $download = Download::factory()->create(['status' => DownloadStatus::Failed]);

    grantAccess()->get(route('downloads.file', $download))->assertStatus(410)
        ->assertSee('data-error-page', false)
        ->assertSee('410')
        ->assertSee(__('ytd.errors.expired'))
        ->assertSee('<title>'.__('ytd.http_errors.gone').' · YTD</title>', false);
});

it('falls back to the generic 4xx page without escaping the title twice', function () {
    $this->delete('/login')->assertStatus(405)
        ->assertSee('data-error-page', false)
        ->assertSee('405')
        ->assertSee(e(__('ytd.http_errors.4xx')), false)
        ->assertDontSee('&amp;#039;', false);
});

it('renders a french 500 page without debug details', function () {
    config(['app.debug' => false]);
    Route::get('/boom', fn () => throw new RuntimeException('secret interne'));

    $this->get('/boom')->assertStatus(500)
        ->assertSee('data-error-page', false)
        ->assertSee('Erreur du serveur')
        ->assertDontSee('secret interne');
});

it('falls back to the generic 5xx page', function () {
    Route::get('/gateway', fn () => abort(502));

    $this->get('/gateway')->assertStatus(502)
        ->assertSee('502')
        ->assertSee(__('ytd.http_errors.5xx'));
});

it('keeps JSON errors for fetch requests', function () {
    $this->getJson('/nope')->assertNotFound()->assertJsonStructure(['message']);
});
