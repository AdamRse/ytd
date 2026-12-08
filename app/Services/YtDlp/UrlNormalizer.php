<?php

declare(strict_types=1);

namespace App\Services\YtDlp;

// Normalise la saisie utilisateur en URL exploitable par yt-dlp (SPEC §Input).
final class UrlNormalizer
{
    public const int MAX_LENGTH = 2048;

    private const string YOUTUBE_ID = '/^[A-Za-z0-9_-]{11}$/';

    private const string YOUTUBE_HOST = '/^((www|m|music)\.)?youtube\.com$/';

    /**
     * URL http(s) normalisée, ou null si la saisie est invalide.
     */
    public function normalize(string $input): ?string
    {
        $input = trim($input);

        if (preg_match(self::YOUTUBE_ID, $input) === 1) {
            return 'https://www.youtube.com/watch?v='.$input;
        }

        if ($input === '' || strlen($input) > self::MAX_LENGTH || preg_match('/\s/', $input) === 1) {
            return null;
        }

        $parts = parse_url($input);

        if ($parts === false
            || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || ($parts['host'] ?? '') === '') {
            return null;
        }

        return $input;
    }

    /**
     * Playlist YouTube sans vidéo ciblée (`list=` sans `v=`), non supportée.
     * Les autres sites sont détectés au probe (`_type: playlist`).
     */
    public function isPlaylistOnly(string $url): bool
    {
        $parts = parse_url($url);

        if ($parts === false || preg_match(self::YOUTUBE_HOST, strtolower($parts['host'] ?? '')) !== 1) {
            return false;
        }

        parse_str($parts['query'] ?? '', $query);

        return isset($query['list'])
            && ! isset($query['v'])
            && in_array(rtrim($parts['path'] ?? '/', '/'), ['', '/playlist', '/watch'], true);
    }
}
