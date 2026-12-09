@extends('layouts.app', ['title' => __('ytd.home.title')])

@section('page', 'home')

@section('content')
    {{-- États (data-states) affichés par resources/js/pages/home.js. --}}
    <div class="space-y-6" data-home
         data-probe-url="{{ route('probe') }}"
         data-downloads-url="{{ route('downloads.store') }}"
         data-labels="{{ json_encode(__('ytd.home.js'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">
        <x-home.url-form />
        <x-home.preview />
        <x-home.progress />
        <x-home.result />
    </div>

    <form method="POST" action="{{ route('logout') }}" class="mt-10 text-center">
        @csrf
        <button type="submit" class="focus-ring rounded text-sm text-muted underline hover:text-text">{{ __('ytd.auth.logout') }}</button>
    </form>
@endsection
