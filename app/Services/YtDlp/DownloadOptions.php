<?php

declare(strict_types=1);

namespace App\Services\YtDlp;

// Valeurs autorisées et forme canonique des options de téléchargement (SPEC §Options).
final class DownloadOptions
{
    public const array MODES = ['video', 'audio'];

    public const array CONTAINERS = ['mp4', 'webm', 'mkv'];

    public const array AUDIO_FORMATS = ['mp3', 'm4a', 'opus', 'flac', 'wav'];

    public const array AUDIO_QUALITIES = ['best', '320', '192', '128'];

    // Formats sans perte : la qualité (débit) ne s'applique pas.
    public const array LOSSLESS_FORMATS = ['flac', 'wav'];

    /**
     * Options validées → tableau canonique trié, limité aux clés pertinentes ([] hors YouTube).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, int|string>
     */
    public static function canonical(ProbeResult $probe, array $input): array
    {
        if (! $probe->isYoutube) {
            return [];
        }

        $options = ($input['mode'] ?? 'video') === 'audio'
            ? self::audio($input)
            : self::video($input);

        ksort($options);

        return $options;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, int|string>
     */
    private static function video(array $input): array
    {
        $height = $input['height'] ?? 'best';

        return [
            'mode' => 'video',
            'height' => $height === 'best' ? 'best' : (int) $height,
            'container' => (string) ($input['container'] ?? 'mp4'),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    private static function audio(array $input): array
    {
        $format = (string) ($input['audio_format'] ?? 'mp3');
        $options = ['mode' => 'audio', 'audio_format' => $format];

        if (! in_array($format, self::LOSSLESS_FORMATS, true)) {
            $options['audio_quality'] = (string) ($input['audio_quality'] ?? 'best');
        }

        return $options;
    }
}
