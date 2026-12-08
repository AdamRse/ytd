<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DownloadStatus;
use Database\Factories\DownloadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

// Un téléchargement et son fichier (SPEC §DataModel).
#[Fillable([
    'url', 'extractor', 'source_id', 'title', 'options', 'cache_key', 'status',
    'cancel_requested', 'progress', 'speed', 'eta', 'file_path', 'file_name',
    'size', 'ephemeral', 'error', 'served_at', 'finished_at',
])]
final class Download extends Model
{
    /** @use HasFactory<DownloadFactory> */
    use HasFactory, HasUlids;

    /**
     * Chemin absolu du fichier, ou null si aucun fichier n'est associé.
     */
    public function absolutePath(): ?string
    {
        if ($this->file_path === null || $this->file_path === '') {
            return null;
        }

        return config('ytd.downloads_path').DIRECTORY_SEPARATOR.$this->file_path;
    }

    public function fileExists(): bool
    {
        $path = $this->absolutePath();

        return $path !== null && is_file($path);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'status' => DownloadStatus::class,
            'cancel_requested' => 'boolean',
            'progress' => 'float',
            'speed' => 'integer',
            'eta' => 'integer',
            'size' => 'integer',
            'ephemeral' => 'boolean',
            'served_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
