<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\YtDlp\UrlNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

// Analyse d'un lien : URL complète ou identifiant YouTube (SPEC §Input).
final class ProbeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'url' => ['required', 'string', 'max:'.UrlNormalizer::MAX_LENGTH],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('url')) {
                    return;
                }

                $url = $this->normalizedUrl();

                if ($url === null) {
                    $validator->errors()->add('url', __('ytd.errors.invalid_url'));
                } elseif (app(UrlNormalizer::class)->isPlaylistOnly($url)) {
                    $validator->errors()->add('url', __('ytd.errors.playlist'));
                }
            },
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['url' => __('ytd.probe.url')];
    }

    public function normalizedUrl(): ?string
    {
        $url = $this->input('url');

        return is_string($url) ? app(UrlNormalizer::class)->normalize($url) : null;
    }
}
