<?php

declare(strict_types=1);

namespace App\Services\YtDlp;

use RuntimeException;

// Erreur yt-dlp ; le message est déjà traduit et affichable tel quel.
final class YtDlpException extends RuntimeException {}
