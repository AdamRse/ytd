<?php

declare(strict_types=1);

namespace App\Services\Downloads\Progress;

// Chemin final du fichier produit par yt-dlp.
final readonly class FileReady
{
    public function __construct(public string $path) {}
}
