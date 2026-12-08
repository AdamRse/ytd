<?php

declare(strict_types=1);

namespace App\Services\Downloads;

use App\Enums\DownloadStatus;
use App\Models\Download;

// Recherche d'un téléchargement réutilisable pour une clé de cache (SPEC §Cache, cas 1 et 2).
final class DownloadLookup
{
    /**
     * Téléchargement terminé dont le fichier existe, sinon téléchargement en cours ; null → en créer un.
     * Les lignes `done` dont le fichier a disparu passent en `failed` (expiré).
     */
    public function reusable(string $cacheKey): ?Download
    {
        $done = Download::query()
            ->where('cache_key', $cacheKey)
            ->where('status', DownloadStatus::Done)
            ->latest('finished_at')
            ->get();

        foreach ($done as $download) {
            if ($download->fileExists()) {
                return $download;
            }

            $download->update([
                'status' => DownloadStatus::Failed,
                'error' => __('ytd.errors.expired'),
                'file_path' => null,
            ]);
        }

        return Download::query()
            ->where('cache_key', $cacheKey)
            ->whereIn('status', DownloadStatus::active())
            ->oldest()
            ->first();
    }
}
