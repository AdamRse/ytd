<?php

declare(strict_types=1);

namespace App\Services\Downloads;

use App\Services\Downloads\Progress\FileReady;
use App\Services\Downloads\Progress\Processing;
use App\Services\Downloads\Progress\Progress;

// Interprète une ligne de sortie de yt-dlp (gabarits de FormatSelector, SPEC §Job).
final class ProgressParser
{
    private const array PROCESSING_PREFIXES = ['[Merger]', '[ExtractAudio]'];

    public function parse(string $line): Progress|Processing|FileReady|null
    {
        $line = trim($line);

        if (str_starts_with($line, 'YTDP ')) {
            return $this->progress(explode(' ', substr($line, 5)));
        }

        if (str_starts_with($line, 'YTDF ')) {
            $path = trim(substr($line, 5));

            return $path === '' ? null : new FileReady($path);
        }

        foreach (self::PROCESSING_PREFIXES as $prefix) {
            if (str_starts_with($line, $prefix)) {
                return new Processing;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $fields  downloaded total total_estimate speed eta
     */
    private function progress(array $fields): Progress
    {
        [$downloaded, $total, $estimate, $speed, $eta] = array_map($this->number(...), array_pad($fields, 5, null));
        $size = $total ?: $estimate;

        $percent = $downloaded !== null && $size
            ? round(min(100, max(0, $downloaded / $size * 100)), 1)
            : null;

        return new Progress(
            $percent,
            $speed === null ? null : (int) round($speed),
            $eta === null ? null : (int) round($eta),
        );
    }

    // yt-dlp écrit « NA » (ou « None ») pour une valeur inconnue.
    private function number(?string $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
