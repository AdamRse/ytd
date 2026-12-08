<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureAccessGranted;

it('redirects a browser request to the login page', function () {
    $this->get('/')->assertRedirect(route('login'));
});

it('returns 401 json for fetch requests', function () {
    $this->getJson('/')
        ->assertUnauthorized()
        ->assertExactJson(['message' => __('ytd.auth.unauthenticated')]);
});

it('returns 401 for event-stream requests', function () {
    $this->get('/', ['Accept' => 'text/event-stream'])
        ->assertUnauthorized()
        ->assertJson(['message' => __('ytd.auth.unauthenticated')]);
});

it('lets a granted session through', function () {
    $this->withoutVite()
        ->withSession([EnsureAccessGranted::SESSION_KEY => true])
        ->get('/')
        ->assertOk()
        ->assertSee('data-page="home"', false);
});

it('rejects a non-strict granted flag', function () {
    $this->withSession([EnsureAccessGranted::SESSION_KEY => '1'])
        ->get('/')
        ->assertRedirect(route('login'));
});

it('trusts forwarded headers from the host proxy', function () {
    $this->withoutVite()
        ->get('/login', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'ytd.example.org'])
        ->assertOk()
        ->assertSee('action="https://ytd.example.org/login"', false);
});
