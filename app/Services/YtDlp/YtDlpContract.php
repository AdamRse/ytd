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

    /**
     * Télécharge l'URL avec les arguments donnés (FormatSelector::args).
     * $onLine reçoit chaque ligne de sortie ; $shouldStop est consulté à chaque tour de boucle (≤ 1 s).
     *
     * @param  list<string>  $args
     * @param  callable(string): void  $onLine
     * @param  callable(): bool  $shouldStop
     * @return bool false si arrêté via $shouldStop
     *
     * @throws YtDlpException message en français destiné à l'utilisateur
     */
    public function download(string $url, array $args, callable $onLine, callable $shouldStop): bool;

    /**
     * Version installée (ex. « 2026.12.06 »), ou null si le binaire ne répond pas.
     */
    public function version(): ?string;

    /**
     * Met à jour le binaire (`-U`) et renvoie la sortie de yt-dlp.
     *
     * @throws YtDlpException si la mise à jour échoue
     */
    public function selfUpdate(): string;
}
