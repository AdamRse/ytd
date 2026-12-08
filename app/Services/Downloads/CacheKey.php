<?php

declare(strict_types=1);

namespace App\Services\Downloads;

use App\Services\YtDlp\ProbeResult;

// Clé de cache d'un téléchargement : même vidéo + mêmes options canoniques (SPEC §Cache).
final class CacheKey
{
    /**
     * @param  array<string, int|string>  $canonicalOptions  voir DownloadOptions::canonical()
     */
    public static function for(ProbeResult $probe, array $canonicalOptions): string
    {
        return sha1($probe->extractor.':'.$probe->id.':'.json_encode($canonicalOptions));
    }
}
