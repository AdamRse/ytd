@extends('layouts.app', ['title' => __('ytd.home.title')])

@section('page', 'home')

@section('content')
    <div class="space-y-4">
        <p class="text-muted">{{ __('ytd.home.placeholder') }}</p>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="text-sm text-muted underline hover:text-text">{{ __('ytd.auth.logout') }}</button>
        </form>
    </div>
@endsection
