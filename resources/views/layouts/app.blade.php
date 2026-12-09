<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ __('ytd.app_name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-surface font-sans text-text antialiased" data-page="@yield('page')">
    <div class="mx-auto flex min-h-screen w-full max-w-xl flex-col px-4 py-6">
        <header class="mb-6">
            <a href="{{ url('/') }}" class="focus-ring rounded text-xl font-bold text-primary hover:text-primary-hover">{{ __('ytd.app_name') }}</a>
            <p class="text-sm text-muted">{{ __('ytd.tagline') }}</p>
        </header>

        <main class="flex-1">
            @yield('content')
        </main>

        @if ($ytdlpVersion)
            <footer class="mt-8 text-center text-xs text-muted" data-ytdlp-version="{{ $ytdlpVersion }}">
                {{ __('ytd.footer.ytdlp_version', ['version' => $ytdlpVersion]) }}
            </footer>
        @endif
    </div>
</body>
</html>
