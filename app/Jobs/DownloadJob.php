<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\DownloadStatus;
use App\Models\Download;
use App\Services\Downloads\FileName;
use App\Services\Downloads\Progress\FileReady;
use App\Services\Downloads\Progress\Processing;
use App\Services\Downloads\Progress\Progress;
use App\Services\Downloads\ProgressParser;
use App\Services\Downloads\StorageManager;
use App\Services\YtDlp\ErrorMapper;
use App\Services\YtDlp\FormatSelector;
use App\Services\YtDlp\ProbeResult;
use App\Services\YtDlp\YtDlpContract;
use App\Services\YtDlp\YtDlpException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Throwable;

// Exécute yt-dlp pour un téléchargement et suit son avancement (SPEC §Job).
final class DownloadJob implements ShouldQueue
{
    use Queueable;

    public const string QUEUE = 'downloads';

    // Écritures de progression en base : au plus une par seconde.
    public const int PROGRESS_WRITE_INTERVAL_MS = 1000;

    // Lignes de sortie conservées pour expliquer un échec sans fichier (ex. --max-filesize).
    private const int KEPT_LINES = 20;

    public int $tries = 1;

    public int $timeout;

    public bool $failOnTimeout = true;

    private ?Carbon $lastProgressWrite = null;

    private ?string $filePath = null;

    /** @var list<string> */
    private array $lastLines = [];

    public function __construct(
        public Download $download,
        public ProbeResult $probe,
    ) {
        $this->timeout = (int) config('ytd.job_timeout');
        $this->onQueue(self::QUEUE);
    }

    public function handle(
        YtDlpContract $ytDlp,
        FormatSelector $formats,
        ProgressParser $parser,
        StorageManager $storage,
        ErrorMapper $errors,
    ): void {
        $download = $this->download->refresh();

        if ($download->status !== DownloadStatus::Queued) {
            return;
        }

        if ($download->cancel_requested) {
            $this->finish(DownloadStatus::Cancelled);

            return;
        }

        // Transition conditionnelle : l'annulation d'un téléchargement en file peut arriver en même temps.
        $started = Download::query()->whereKey($download->id)
            ->where('status', DownloadStatus::Queued)
            ->update(['status' => DownloadStatus::Running, 'updated_at' => now()]);

        if ($started === 0) {
            return;
        }

        $download->refresh();
        File::ensureDirectoryExists($this->directory());

        $args = $formats->args($this->probe, $download->options, $this->directory().DIRECTORY_SEPARATOR.$download->id);

        try {
            $completed = $ytDlp->download(
                $download->url,
                $args,
                fn (string $line) => $this->handleLine($parser->parse($line), $line),
                fn (): bool => (bool) Download::query()->whereKey($download->id)->value('cancel_requested'),
            );
        } catch (YtDlpException $e) {
            $this->finish(DownloadStatus::Failed, $e->getMessage());

            return;
        }

        if (! $completed) {
            $this->finish(DownloadStatus::Cancelled);

            return;
        }

        if ($this->filePath === null || ! is_file($this->filePath)) {
            $this->finish(DownloadStatus::Failed, $errors->message(implode("\n", $this->lastLines), 'download_failed'));

            return;
        }

        $download->fill([
            'file_path' => basename($this->filePath),
            'file_name' => FileName::for($download->title, pathinfo($this->filePath, PATHINFO_EXTENSION)),
            'size' => (int) filesize($this->filePath),
        ]);

        $storage->admit($download);
    }

    // Échec inattendu (exception, timeout du worker).
    public function failed(?Throwable $exception): void
    {
        if ($this->download->refresh()->status->isTerminal()) {
            return;
        }

        $this->finish(DownloadStatus::Failed, __('ytd.errors.download_failed'));
    }

    private function handleLine(Progress|Processing|FileReady|null $event, string $line): void
    {
        match (true) {
            $event instanceof Progress => $this->writeProgress($event),
            $event instanceof Processing => $this->download->update([
                'status' => DownloadStatus::Processing, 'progress' => null, 'speed' => null, 'eta' => null,
            ]),
            $event instanceof FileReady => $this->filePath = $event->path,
            default => $this->keepLine($line),
        };
    }

    private function writeProgress(Progress $progress): void
    {
        if ($this->lastProgressWrite !== null
            && $this->lastProgressWrite->diffInMilliseconds(now()) < self::PROGRESS_WRITE_INTERVAL_MS) {
            return;
        }

        $this->lastProgressWrite = now();
        $this->download->update([
            'progress' => $progress->percent,
            'speed' => $progress->speed,
            'eta' => $progress->eta,
        ]);
    }

    private function keepLine(string $line): void
    {
        $this->lastLines[] = $line;
        $this->lastLines = array_slice($this->lastLines, -self::KEPT_LINES);
    }

    // État terminal sans fichier : supprime les fichiers partiels {ulid}.*.
    private function finish(DownloadStatus $status, ?string $error = null): void
    {
        File::delete(File::glob($this->directory().DIRECTORY_SEPARATOR.$this->download->id.'.*'));

        $this->download->update([
            'status' => $status,
            'error' => $error,
            'file_path' => null,
            'speed' => null,
            'eta' => null,
            'finished_at' => now(),
        ]);
    }

    private function directory(): string
    {
        return (string) config('ytd.downloads_path');
    }
}
