<?php

declare(strict_types=1);

it('uses french as locale', function () {
    $errors = validator(['url' => ''], ['url' => 'required'])->errors();

    expect(app()->getLocale())->toBe('fr')
        ->and($errors->first('url'))->toBe('Le champ URL est obligatoire.')
        ->and(__('auth.failed'))->toBe('Ces identifiants ne correspondent pas.');
});

it('renders the layout', function () {
    $this->withoutVite();

    $view = $this->blade(
        '@extends("layouts.app") @section("page", "test") @section("content") <p>Contenu</p> @endsection'
    );

    $view->assertSee('<html lang="fr">', false)
        ->assertSee('<meta name="csrf-token"', false)
        ->assertSee('data-page="test"', false)
        ->assertSee(__('ytd.app_name'))
        ->assertSee(__('ytd.tagline'))
        ->assertSee('Contenu')
        ->assertDontSee('<script>', false);
});

it('no longer ships the welcome page', function () {
    expect(view()->exists('welcome'))->toBeFalse();
});
