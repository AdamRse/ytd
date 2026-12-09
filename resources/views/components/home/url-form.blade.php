{{-- Saisie du lien à analyser. --}}
<form data-states="input probing preview" data-url-form class="space-y-2" novalidate>
    <label for="url" class="block text-sm text-muted">{{ __('ytd.home.url_label') }}</label>
    <div class="flex gap-2">
        <input id="url" name="url" type="text" inputmode="url" required autofocus autocomplete="off" data-focus="input"
               placeholder="{{ __('ytd.home.url_placeholder') }}" aria-describedby="url-error" data-url-input
               class="min-w-0 flex-1 rounded-md border border-border bg-surface px-3 py-2 text-text focus-ring focus:border-primary disabled:opacity-60">
        <x-button type="submit" data-probe-button>{{ __('ytd.home.analyze') }}</x-button>
    </div>
    <p id="url-error" class="text-sm text-danger" role="alert" hidden data-url-error></p>
</form>

<div data-states="probing" hidden role="status" tabindex="-1" data-focus="probing" class="flex items-center gap-2 text-muted focus:outline-none">
    <span class="size-4 animate-spin rounded-full motion-reduce:animate-none border-2 border-border border-t-primary" aria-hidden="true"></span>
    {{ __('ytd.home.probing') }}
</div>
