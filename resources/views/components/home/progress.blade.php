{{-- Suivi d'un téléchargement en cours (alimenté par le flux SSE). --}}
<section data-states="progress" hidden class="space-y-3 rounded-lg border border-border bg-surface-alt p-4">
    <p data-progress-title class="font-semibold break-words"></p>

    <div role="progressbar" aria-label="{{ __('ytd.home.progress_label') }}" aria-valuemin="0" aria-valuemax="100"
         data-progress-bar class="h-2 overflow-hidden rounded-full bg-surface">
        <div data-progress-fill class="h-full w-0 bg-primary transition-[width] duration-500"></div>
    </div>

    <div class="flex justify-between gap-2 text-sm text-muted">
        <span data-progress-status aria-live="polite"></span>
        <span data-progress-details></span>
    </div>

    <x-button variant="secondary" data-cancel-button class="w-full">{{ __('ytd.home.cancel') }}</x-button>
</section>
