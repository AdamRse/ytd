<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureAccessGranted;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    $this->withoutVite();
    config(['ytd.password_hash' => Hash::make('secret-pass')]);
    RateLimiter::clear('login|127.0.0.1');
});

it('shows the login form', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee(__('ytd.auth.title'))
        ->assertSee('name="password"', false)
        ->assertSee('data-page="login"', false);
});

it('redirects an already granted session away from the login form', function () {
    $this->withSession([EnsureAccessGranted::SESSION_KEY => true])
        ->get('/login')
        ->assertRedirect(route('home'));
});

it('grants access with the right password', function () {
    $this->post('/login', ['password' => 'secret-pass'])
        ->assertRedirect(route('home'))
        ->assertSessionHas(EnsureAccessGranted::SESSION_KEY, true);

    $this->get('/')->assertOk()->assertSee(__('ytd.auth.logout'));
});

it('redirects to the intended url after login', function () {
    $this->get('/?foo=bar')->assertRedirect(route('login'));

    $this->post('/login', ['password' => 'secret-pass'])->assertHeader('Location', url('/').'/?foo=bar');
});

it('regenerates the session id on login', function () {
    $this->get('/login');
    $before = session()->getId();

    $this->post('/login', ['password' => 'secret-pass']);

    expect(session()->getId())->not->toBe($before);
});

it('rejects a wrong password with a generic message', function () {
    $this->from('/login')->post('/login', ['password' => 'nope'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['password' => __('auth.failed')])
        ->assertSessionMissing(EnsureAccessGranted::SESSION_KEY);
});

it('requires a password', function () {
    $this->post('/login', ['password' => ''])
        ->assertSessionHasErrors('password');
});

it('always fails and logs a warning when no hash is configured', function () {
    config(['ytd.password_hash' => '']);
    Log::spy();

    $this->post('/login', ['password' => ''])->assertSessionHasErrors('password');
    $this->post('/login', ['password' => 'anything'])
        ->assertSessionHasErrors(['password' => __('auth.failed')])
        ->assertSessionMissing(EnsureAccessGranted::SESSION_KEY);

    Log::shouldHaveReceived('warning')->once();
});

it('throttles after 5 failed attempts per minute', function () {
    foreach (range(1, 5) as $_) {
        $this->post('/login', ['password' => 'nope'])->assertSessionHasErrors(['password' => __('auth.failed')]);
    }

    // Même le bon mot de passe est refusé pendant le blocage.
    $this->post('/login', ['password' => 'secret-pass'])
        ->assertSessionHasErrors('password')
        ->assertSessionMissing(EnsureAccessGranted::SESSION_KEY);

    expect(session('errors')->first('password'))->toStartWith('Trop de tentatives de connexion');

    $this->travel(61)->seconds();

    $this->post('/login', ['password' => 'secret-pass'])
        ->assertSessionHas(EnsureAccessGranted::SESSION_KEY, true);
});

it('resets the failure counter on success', function () {
    foreach (range(1, 4) as $_) {
        $this->post('/login', ['password' => 'nope']);
    }
    $this->post('/login', ['password' => 'secret-pass'])->assertSessionHas(EnsureAccessGranted::SESSION_KEY, true);

    expect(RateLimiter::attempts('login|127.0.0.1'))->toBe(0);
});

it('logs out and invalidates the session', function () {
    $this->withSession([EnsureAccessGranted::SESSION_KEY => true])
        ->post('/logout')
        ->assertRedirect(route('login'))
        ->assertSessionMissing(EnsureAccessGranted::SESSION_KEY);

    $this->get('/')->assertRedirect(route('login'));
});

it('requires access to log out', function () {
    $this->post('/logout')->assertRedirect(route('login'));
});
