<?php

declare(strict_types=1);

namespace App\Services\Downloads;

use Illuminate\Support\Str;

// Nom de fichier proposé au téléchargement : titre assaini + extension.
final class FileName
{
    public const int MAX_LENGTH = 150;

    public static function for(string $title, string $extension): string
    {
        // Caractères interdits sous Windows/macOS/Linux et caractères de contrôle.
        $name = preg_replace('/[\/\\\\:*?"<>|\p{Cc}]+/u', ' ', $title) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '', " .\t");
        $name = rtrim(Str::substr($name, 0, self::MAX_LENGTH), ' .');

        if ($name === '') {
            $name = 'video';
        }

        return $extension === '' ? $name : $name.'.'.$extension;
    }
}
