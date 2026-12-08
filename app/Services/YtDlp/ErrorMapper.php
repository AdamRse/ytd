<?php

declare(strict_types=1);

namespace App\Services\YtDlp;

// Traduit la sortie d'erreur de yt-dlp en message français (clés `ytd.errors.*`).
final class ErrorMapper
{
    /**
     * Motif (regex insensible à la casse) → clé de traduction, testés dans l'ordre :
     * les plus spécifiques d'abord. Nouvelle erreur : ajouter une ligne ici + la clé dans lang/fr/ytd.php.
     */
    private const array PATTERNS = [
        '/larger than max-filesize/' => 'too_large',
        '/confirm you.?re not a bot/' => 'bot',
        '/members[- ]only|join this channel|available to this channel.?s members/' => 'members_only',
        '/requires payment|available for (purchase|rental)|paid content/' => 'paid',
        '/premieres in|premiere will begin/' => 'premiere',
        '/live event will begin|has not started yet|is upcoming/' => 'live_not_started',
        '/private video|video is private|this account is private/' => 'private',
        '/confirm your age|age[- ]restricted|inappropriate for some users|login required|requires authentication|sign in to view|only works when logged.?in|account credentials/' => 'login_required',
        '/available in your country|geo[- ]?restrict/' => 'geo',
        '/unsupported url/' => 'unsupported',
        '/video unavailable|has been removed|does not exist|no longer available|http error 404|account .* terminated/' => 'unavailable',
        '/unable to download webpage|failed to resolve|name or service not known|temporary failure in name resolution|connection (refused|reset)|network is unreachable|timed out/' => 'network',
    ];

    /**
     * @param  string  $fallback  clé utilisée si aucun motif ne correspond
     */
    public function message(string $stderr, string $fallback = 'unknown'): string
    {
        return __('ytd.errors.'.$this->key($stderr, $fallback), ['max' => config('ytd.file_max_mb')]);
    }

    public function key(string $stderr, string $fallback = 'unknown'): string
    {
        foreach (self::PATTERNS as $pattern => $key) {
            if (preg_match($pattern.'iu', $stderr) === 1) {
                return $key;
            }
        }

        return $fallback;
    }
}
