<?php

declare(strict_types=1);

namespace App\Services\YtDlp;

use Illuminate\Container\Attributes\Config;

// Traduit les options canoniques en arguments yt-dlp (SPEC §FormatMapping). Jamais de --recode-video (CPU).
final class FormatSelector
{
    // Ligne de progression lue par le job : "YTDP downloaded total total_estimate speed eta".
    public const string PROGRESS_TEMPLATE = 'download:YTDP %(progress.downloaded_bytes)s %(progress.total_bytes)s %(progress.total_bytes_estimate)s %(progress.speed)s %(progress.eta)s';

    // Ligne émise avec le chemin final du fichier : "YTDF /chemin".
    public const string FILEPATH_TEMPLATE = 'after_move:YTDF %(filepath)s';

    // Préférences de codecs compatibles avec le conteneur, pour fusionner sans ré-encoder.
    // « res » d'abord : sinon le codec prime sur la définition (ex. h264 360p choisi au lieu de 1080p).
    private const array CONTAINER_SORT = [
        'mp4' => 'res,vcodec:h264,acodec:m4a',
        'webm' => 'res,vcodec:vp9,acodec:opus',
    ];

    // Flux audio natif préféré en qualité « best » : extraction sans conversion.
    private const array NATIVE_AUDIO = [
        'm4a' => 'ba[ext=m4a]/ba',
        'opus' => 'ba[acodec=opus]/ba',
    ];

    public function __construct(
        #[Config('ytd.file_max_mb')] private readonly int $fileMaxMb,
    ) {}

    /**
     * Arguments yt-dlp hors binaire, `--` et URL.
     *
     * @param  array<string, int|string>  $options  options canoniques (DownloadOptions::canonical)
     * @param  string  $outputBase  chemin sans extension, ex. {downloads}/{ulid}
     * @return list<string>
     */
    public function args(ProbeResult $probe, array $options, string $outputBase): array
    {
        $args = [
            '--no-playlist', '--newline', '--no-colors', '--no-mtime',
            '-o', $outputBase.'.%(ext)s',
            '--max-filesize', $this->fileMaxMb.'M',
            '--progress-template', self::PROGRESS_TEMPLATE,
            '--print', self::FILEPATH_TEMPLATE,
            // --print implique --quiet, qui masquerait la progression et les lignes [Merger].
            '--no-quiet',
        ];

        if (! $probe->isYoutube || $options === []) {
            return $args;
        }

        return [...$args, ...($options['mode'] === 'audio' ? $this->audio($options) : $this->video($options))];
    }

    /**
     * @param  array<string, int|string>  $options
     * @return list<string>
     */
    private function video(array $options): array
    {
        $container = (string) $options['container'];
        $filter = $options['height'] === 'best' ? '' : '[height<='.$options['height'].']';

        $args = ['-f', "bv*{$filter}+ba/b{$filter}", '--merge-output-format', $container];

        if (isset(self::CONTAINER_SORT[$container])) {
            $args = [...$args, '-S', self::CONTAINER_SORT[$container]];
        }

        return $args;
    }

    /**
     * @param  array<string, int|string>  $options
     * @return list<string>
     */
    private function audio(array $options): array
    {
        $format = (string) $options['audio_format'];
        $quality = $options['audio_quality'] ?? null;

        $selector = $quality === 'best' && isset(self::NATIVE_AUDIO[$format]) ? self::NATIVE_AUDIO[$format] : 'ba';
        $args = ['-f', $selector, '-x', '--audio-format', $format];

        if ($quality !== null) {
            $args = [...$args, '--audio-quality', $quality === 'best' ? '0' : $quality.'K'];
        }

        return $args;
    }
}
