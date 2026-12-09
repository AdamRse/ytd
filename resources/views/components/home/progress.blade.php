{{-- Suivi d'un téléchargement en cours (alimenté par le flux SSE). --}}
<section data-states="progress" hidden class="space-y-3 rounded-lg border border-border bg-surface-alt p-4">
    <p data-progress-title class="font-semibold break-words"></p>

    <div role="progressbar" aria-label="{{ __('ytd.home.progress_label') }}" aria-valuemin="0" aria-valuemax="100"
         data-progress-bar class="h-2 overflow-hidden rounded-full bg-surface">
        <div data-progress-fill class="h-full w-0 bg-primary transition-[width] duration-500 motion-reduce:animate-none motion-reduce:transition-none"></div>
    </div>

    <div class="flex justify-between gap-2 text-sm text-muted">
        <span data-progress-status aria-live="polite"></span>
        <span data-progress-details></span>
    </div>

    <p data-cancel-error hidden role="alert" class="text-sm text-danger"></p>

    <x-button variant="secondary" data-cancel-button data-focus="progress" class="w-full">{{ __('ytd.home.cancel') }}</x-button>
</section>
