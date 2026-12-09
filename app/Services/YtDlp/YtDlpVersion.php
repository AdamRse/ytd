<?php

declare(strict_types=1);

namespace App\Services\YtDlp;

use Illuminate\Support\Facades\Cache;

// Version de yt-dlp affichée dans le pied de page, en cache 1 h (SPEC §YtDlpUpdate).
final class YtDlpVersion
{
    public const string CACHE_KEY = 'ytd.ytdlp_version';

    public const int TTL = 3600;

    public function __construct(private readonly YtDlpContract $ytDlp) {}

    public function current(): ?string
    {
        return Cache::remember(self::CACHE_KEY, self::TTL, fn () => $this->ytDlp->version());
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
