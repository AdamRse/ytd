<?php

declare(strict_types=1);

namespace App\Services\YtDlp;

// Point d'accès unique à yt-dlp ; remplacé par FakeYtDlp dans les tests.
interface YtDlpContract
{
    /**
     * Analyse une URL (métadonnées + formats disponibles) sans rien télécharger.
     *
     * @throws YtDlpException message en français destiné à l'utilisateur
     */
    public function probe(string $url): ProbeResult;
}
