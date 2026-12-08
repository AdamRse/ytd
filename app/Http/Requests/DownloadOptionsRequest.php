<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\YtDlp\DownloadOptions;
use App\Services\YtDlp\ProbeResult;
use App\Services\YtDlp\ProbeStore;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Démarrage d'un téléchargement : token de probe + options (SPEC §Options).
final class DownloadOptionsRequest extends FormRequest
{
    private ?ProbeResult $probe = null;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'token' => ['required', 'string', 'ulid'],
            'options' => ['sometimes', 'array'],
        ];

        $probe = $this->probe();

        // Hors YouTube : aucune option, valeurs envoyées ignorées.
        if ($probe === null || ! $probe->isYoutube) {
            return $rules;
        }

        return [
            ...$rules,
            'options' => ['required', 'array'],
            'options.mode' => ['required', Rule::in(DownloadOptions::MODES)],
            // Champs de l'autre mode ignorés (ex. champs masqués envoyés par l'interface).
            'options.height' => ['exclude_unless:options.mode,video', 'nullable', Rule::in(['best', ...array_map('strval', $probe->heights)])],
            'options.container' => ['exclude_unless:options.mode,video', 'nullable', Rule::in(DownloadOptions::CONTAINERS)],
            'options.audio_format' => ['exclude_unless:options.mode,audio', 'nullable', Rule::in(DownloadOptions::AUDIO_FORMATS)],
            'options.audio_quality' => ['exclude_unless:options.mode,audio', 'nullable', Rule::in(DownloadOptions::AUDIO_QUALITIES)],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $validator->errors()->has('token') && $this->probe() === null) {
                    $validator->errors()->add('token', __('ytd.errors.probe_expired'));
                }
            },
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'options.mode' => __('ytd.options.mode'),
            'options.height' => __('ytd.options.height'),
            'options.container' => __('ytd.options.container'),
            'options.audio_format' => __('ytd.options.audio_format'),
            'options.audio_quality' => __('ytd.options.audio_quality'),
        ];
    }

    // Probe associé au token (null si absent ou expiré).
    public function probe(): ?ProbeResult
    {
        $token = $this->input('token');

        if ($this->probe === null && is_string($token) && $token !== '') {
            $this->probe = app(ProbeStore::class)->get($token);
        }

        return $this->probe;
    }

    /** @return array<string, int|string> */
    public function canonicalOptions(): array
    {
        /** @var ProbeResult $probe validé par after() */
        $probe = $this->probe();

        return DownloadOptions::canonical($probe, (array) $this->validated('options', []));
    }
}
