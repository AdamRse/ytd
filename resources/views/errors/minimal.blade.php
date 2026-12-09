{{-- Gabarit des pages d'erreur HTTP : remplace celui de Laravel (vues errors::404, 419, 500…, titres traduits par lang/fr.json). --}}
{{-- Les sections sont déjà échappées : on décode le titre, le layout l'échappe à nouveau. --}}
@extends('layouts.app', ['title' => html_entity_decode(trim($__env->yieldContent('title')), ENT_QUOTES)])

@section('content')
    <section class="space-y-4 rounded-lg border border-border bg-surface-alt p-6 text-center" data-error-page>
        <p class="text-4xl font-bold text-primary">@yield('code')</p>
        <h1 class="text-lg font-semibold break-words">@yield('message')</h1>
        <x-button href="{{ url('/') }}" class="w-full">{{ __('ytd.http_errors.home') }}</x-button>
    </section>
@endsection
