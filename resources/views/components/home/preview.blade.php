{{-- Aperçu de la vidéo analysée et options de téléchargement (SPEC §Options). --}}
@php
    use App\Services\YtDlp\DownloadOptions;

    $field = 'w-full rounded-md border border-border bg-surface px-3 py-2 text-text focus-ring focus:border-primary';
@endphp

<section data-states="preview" hidden class="space-y-4 rounded-lg border border-border bg-surface-alt p-4">
    <div class="flex gap-3">
        <img data-preview-thumbnail alt="" referrerpolicy="no-referrer" hidden
             class="aspect-video w-32 shrink-0 rounded bg-surface object-cover">
        <div class="min-w-0">
            <h2 data-preview-title tabindex="-1" data-focus="preview" class="font-semibold break-words focus:outline-none"></h2>
            <p data-preview-duration class="text-sm text-muted"></p>
        </div>
    </div>

    <form data-options-form class="space-y-4" novalidate>
        <fieldset data-youtube-options class="space-y-4">
            <legend class="sr-only">{{ __('ytd.home.options_legend') }}</legend>

            <div class="flex gap-4" role="radiogroup" aria-label="{{ __('ytd.home.mode') }}">
                @foreach (DownloadOptions::MODES as $mode)
                    <label class="flex items-center gap-2">
                        <input type="radio" name="mode" value="{{ $mode }}" @checked($loop->first) class="focus-ring accent-primary">
                        {{ __('ytd.home.'.$mode) }}
                    </label>
                @endforeach
            </div>

            <div data-mode-fields="video" class="grid grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label for="height" class="block text-sm text-muted">{{ __('ytd.home.height') }}</label>
                    <select id="height" name="height" data-height-select class="{{ $field }}"></select>
                </div>
                <div class="space-y-1">
                    <label for="container" class="block text-sm text-muted">{{ __('ytd.home.container') }}</label>
                    <select id="container" name="container" class="{{ $field }}">
                        @foreach (DownloadOptions::CONTAINERS as $container)
                            <option value="{{ $container }}">{{ strtoupper($container) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div data-mode-fields="audio" hidden class="grid grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label for="audio_format" class="block text-sm text-muted">{{ __('ytd.home.audio_format') }}</label>
                    <select id="audio_format" name="audio_format" data-audio-format-select
                            data-lossless="{{ implode(' ', DownloadOptions::LOSSLESS_FORMATS) }}" class="{{ $field }}">
                        @foreach (DownloadOptions::AUDIO_FORMATS as $format)
                            <option value="{{ $format }}">{{ strtoupper($format) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="space-y-1" data-audio-quality-field>
                    <label for="audio_quality" class="block text-sm text-muted">{{ __('ytd.home.audio_quality') }}</label>
                    <select id="audio_quality" name="audio_quality" class="{{ $field }}">
                        @foreach (DownloadOptions::AUDIO_QUALITIES as $quality)
                            <option value="{{ $quality }}">{{ $quality === 'best' ? __('ytd.home.js.best') : __('ytd.home.kbps', ['value' => $quality]) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </fieldset>

        <p data-default-format hidden class="text-sm text-muted">{{ __('ytd.home.default_format') }}</p>
        <p data-start-error hidden role="alert" class="text-sm text-danger"></p>

        <x-button type="submit" data-start-button class="w-full">{{ __('ytd.home.start') }}</x-button>
    </form>
</section>
