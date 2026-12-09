{{-- Fin du téléchargement : fichier prêt, ou erreur. --}}
<section data-states="done" hidden class="space-y-3 rounded-lg border border-border bg-surface-alt p-4">
    <p class="font-semibold text-success" role="status">{{ __('ytd.home.done') }}</p>
    <p id="done-file" data-done-file class="text-sm text-muted break-words"></p>
    <x-button href="#" data-download-link data-focus="done" aria-describedby="done-file" class="w-full">{{ __('ytd.home.download') }}</x-button>
    <x-button variant="secondary" data-new-button class="w-full">{{ __('ytd.home.new') }}</x-button>
</section>

<section data-states="error" hidden class="space-y-3 rounded-lg border border-border bg-surface-alt p-4">
    <p id="error-message" data-error-message role="alert" class="text-danger break-words"></p>
    <div class="flex gap-2">
        <x-button data-retry-button data-focus="error" aria-describedby="error-message" class="flex-1">{{ __('ytd.home.retry') }}</x-button>
        <x-button variant="secondary" data-new-button class="flex-1">{{ __('ytd.home.new') }}</x-button>
    </div>
</section>
