@extends('layouts.app', ['title' => __('ytd.auth.title')])

@section('page', 'login')

@section('content')
    <form method="POST" action="{{ route('login.store') }}" class="space-y-4 rounded-lg border border-border bg-surface-alt p-6">
        @csrf

        <h1 class="text-lg font-semibold">{{ __('ytd.auth.title') }}</h1>

        <div class="space-y-1">
            <label for="password" class="block text-sm text-muted">{{ __('ytd.auth.password') }}</label>
            <input id="password" name="password" type="password" required autofocus autocomplete="current-password"
                   @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
                   class="w-full rounded-md border border-border bg-surface px-3 py-2 text-text focus-ring focus:border-primary">
            @error('password')
                <p id="password-error" class="text-sm text-danger" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="focus-ring w-full rounded-md bg-primary px-4 py-2 font-medium text-primary-contrast hover:bg-primary-hover">
            {{ __('ytd.auth.submit') }}
        </button>
    </form>
@endsection
