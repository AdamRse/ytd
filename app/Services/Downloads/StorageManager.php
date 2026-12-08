<?php

declare(strict_types=1);

namespace App\Services\Downloads;

use App\Enums\DownloadStatus;
use App\Models\Download;
use App\Services\YtDlp\ProbeResult;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\Cache;

// Limites de taille, fichiers éphémères et éviction des fichiers conservés (SPEC §Storage).
final class StorageManager
{
    public const string LOCK = 'ytd-storage';

    private const int MB = 1024 * 1024;

    public function __construct(
        #[Config('ytd.storage_max_mb')] private readonly int $storageMaxMb,
        #[Config('ytd.file_max_mb')] private readonly int $fileMaxMb,
    ) {}

    /**
     * Taille totale des fichiers conservés (done et non éphémères), en octets.
     */
    public function keptBytes(): int
    {
        return (int) Download::query()
            ->where('status', DownloadStatus::Done)
            ->where('ephemeral', false)
            ->sum('size');
    }

    /**
     * Fin de job : `file_path` et `size` déjà renseignés. Passe le téléchargement en `done`
     * (éventuellement éphémère, en évinçant les plus anciens) ou en `failed` si trop volumineux.
     * Sous verrou pour que deux workers ne calculent pas le total en même temps.
     */
    public function admit(Download $download): void
    {
        Cache::lock(self::LOCK, 60)->block(30, function () use ($download): void {
            $size = (int) $download->size;

            if ($size > $this->fileMaxMb * self::MB) {
                $this->deleteFile($download);
                $download->update([
                    'status' => DownloadStatus::Failed,
                    'error' => __('ytd.errors.too_large', ['max' => $this->fileMaxMb]),
                    'file_path' => null,
                    'finished_at' => now(),
                ]);

                return;
            }

            $ephemeral = $size > $this->storageMaxMb * self::MB;

            if (! $ephemeral) {
                $this->evictFor($download, $size);
            }

            $download->update([
                'status' => DownloadStatus::Done,
                'progress' => 100.0,
                'speed' => null,
                'eta' => null,
                'ephemeral' => $ephemeral,
                'finished_at' => now(),
            ]);
        });
    }

    /**
     * Pré-contrôle avant mise en file : true seulement si l'estimation basse dépasse déjà file_max.
     * Vidéo YouTube uniquement (taille audio après conversion imprévisible) ; inconnu → false.
     *
     * @param  array<string, int|string>  $options  options canoniques
     */
    public function exceedsFileMax(ProbeResult $probe, array $options): bool
    {
        if (! $probe->isYoutube || ($options['mode'] ?? null) !== 'video') {
            return false;
        }

        $estimate = $this->videoLowerBound($probe, $options['height'] ?? 'best');

        return $estimate !== null && $estimate > $this->fileMaxMb * self::MB;
    }

    /**
     * Plus petite taille plausible à la hauteur retenue : combiné seul, ou vidéo + plus petit audio.
     */
    private function videoLowerBound(ProbeResult $probe, int|string $height): ?int
    {
        $target = collect($probe->heights)->first(fn (int $h) => $height === 'best' || $h <= $height);

        if ($target === null) {
            return null;
        }

        $formats = collect($probe->formats)->whereNotNull('size');
        $audio = $formats->where('video', false)->where('audio', true)->min('size') ?? 0;

        return $formats
            ->where('video', true)
            ->where('height', $target)
            ->map(fn (array $f) => $f['audio'] ? $f['size'] : $f['size'] + $audio)
            ->min();
    }

    /**
     * Évince les fichiers conservés les plus anciens jusqu'à ce que le total + $size tienne.
     */
    private function evictFor(Download $download, int $size): void
    {
        $limit = $this->storageMaxMb * self::MB;
        $total = $this->keptBytes() + $size;

        if ($total <= $limit) {
            return;
        }

        $candidates = Download::query()
            ->where('status', DownloadStatus::Done)
            ->where('ephemeral', false)
            ->whereKeyNot($download->getKey())
            ->orderBy('finished_at')
            ->get();

        foreach ($candidates as $old) {
            if ($total <= $limit) {
                break;
            }

            $this->deleteFile($old);
            $old->update([
                'status' => DownloadStatus::Failed,
                'error' => __('ytd.errors.expired'),
                'file_path' => null,
            ]);
            $total -= (int) $old->size;
        }
    }

    private function deleteFile(Download $download): void
    {
        $path = $download->absolutePath();

        if ($path !== null && is_file($path)) {
            unlink($path);
        }
    }
}
