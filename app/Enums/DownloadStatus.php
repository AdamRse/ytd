<?php

declare(strict_types=1);

namespace App\Enums;

// États d'un téléchargement (SPEC §DataModel).
enum DownloadStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Processing = 'processing';
    case Done = 'done';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    /**
     * États en cours : un nouveau démarrage identique s'y rattache (SPEC §Cache).
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::Queued, self::Running, self::Processing];
    }

    public function isTerminal(): bool
    {
        return ! in_array($this, self::active(), true);
    }
}
