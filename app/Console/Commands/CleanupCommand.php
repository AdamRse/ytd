<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\DownloadStatus;
use App\Models\Download;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('ytd:cleanup')]
#[Description('Supprime les fichiers expirés ou orphelins, termine les jobs bloqués et purge l\'historique')]
final class CleanupCommand extends Command
{
    // Marge au-delà du timeout d'un job avant de le considérer comme bloqué (secondes).
    private const int STALE_MARGIN = 300;

    // Durée de conservation des lignes terminées sans fichier (jours).
    private const int HISTORY_DAYS = 30;

    public function handle(): int
    {
        $this->info(__('ytd.cleanup_command.summary', [
            'ephemeral' => $this->expireEphemeral(),
            'stale' => $this->failStale(),
            'orphans' => $this->deleteOrphans(),
            'rows' => $this->purgeHistory(),
        ]));

        return self::SUCCESS;
    }

    /**
     * Éphémères servis ou dont le TTL est dépassé : fichier supprimé, ligne expirée.
     */
    private function expireEphemeral(): int
    {
        $rows = Download::query()
            ->where('status', DownloadStatus::Done)
            ->where('ephemeral', true)
            ->where(fn ($q) => $q
                ->whereNotNull('served_at')
                ->orWhere('finished_at', '<', now()->subMinutes((int) config('ytd.ephemeral_ttl'))))
            ->get();

        foreach ($rows as $download) {
            $path = $download->absolutePath();

            if ($path !== null) {
                File::delete($path);
            }

            $download->update([
                'status' => DownloadStatus::Failed,
                'error' => __('ytd.errors.expired'),
                'file_path' => null,
            ]);
        }

        return $rows->count();
    }

    /**
     * Jobs actifs sans mise à jour depuis plus que leur timeout : worker mort.
     */
    private function failStale(): int
    {
        $rows = Download::query()
            ->whereIn('status', DownloadStatus::active())
            ->where('updated_at', '<', now()->subSeconds((int) config('ytd.job_timeout') + self::STALE_MARGIN))
            ->get();

        foreach ($rows as $download) {
            File::delete(File::glob($this->directory().DIRECTORY_SEPARATOR.$download->id.'.*'));

            $download->update([
                'status' => DownloadStatus::Failed,
                'error' => __('ytd.errors.interrupted'),
                'file_path' => null,
                'speed' => null,
                'eta' => null,
                'finished_at' => now(),
            ]);
        }

        return $rows->count();
    }

    /**
     * Fichiers sans ligne active (partiels {id}.*) ni ligne done (file_path).
     * Les fichiers sont listés avant la requête : une ligne est toujours créée avant son fichier.
     */
    private function deleteOrphans(): int
    {
        if (! File::isDirectory($this->directory())) {
            return 0;
        }

        $files = collect(File::files($this->directory()))
            ->map(fn (\SplFileInfo $file) => $file->getFilename())
            ->reject(fn (string $name) => str_starts_with($name, '.'));

        if ($files->isEmpty()) {
            return 0;
        }

        $activeIds = Download::query()
            ->whereIn('status', DownloadStatus::active())
            ->pluck('id')
            ->map(fn (string $id) => strtolower($id))
            ->flip();

        $donePaths = Download::query()
            ->where('status', DownloadStatus::Done)
            ->whereNotNull('file_path')
            ->pluck('file_path')
            ->flip();

        $orphans = $files->reject(fn (string $name) => $donePaths->has($name)
            || $activeIds->has(strtolower(strtok($name, '.'))));

        File::delete($orphans->map(fn (string $name) => $this->directory().DIRECTORY_SEPARATOR.$name)->all());

        return $orphans->count();
    }

    /**
     * Lignes terminées sans fichier, créées il y a plus de HISTORY_DAYS jours.
     */
    private function purgeHistory(): int
    {
        return Download::query()
            ->whereNotIn('status', DownloadStatus::active())
            ->whereNull('file_path')
            ->where('created_at', '<', now()->subDays(self::HISTORY_DAYS))
            ->delete();
    }

    private function directory(): string
    {
        return (string) config('ytd.downloads_path');
    }
}
