<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\DownloadStatus;
use App\Models\Download;
use Illuminate\Support\Sleep;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Flux SSE de progression d'un téléchargement (SPEC §SSE).
final class DownloadEventsController extends Controller
{
    public function __invoke(Download $download): StreamedResponse
    {
        // Libère la session avant la boucle : le flux ne doit bloquer aucune autre requête.
        session()->save();

        return response()->stream(fn () => $this->loop($download), 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function loop(Download $download): void
    {
        $interval = max(1, (int) config('ytd.sse.interval'));
        $ticks = max(1, intdiv((int) config('ytd.sse.max_seconds'), $interval));
        $pingTicks = max(1, intdiv((int) config('ytd.sse.ping_seconds'), $interval));

        $this->send("retry: 2000\n\n");

        $last = null;
        $idle = 0;

        for ($tick = 0; $tick < $ticks; $tick++) {
            $fresh = $download->fresh();

            // Ligne supprimée entre-temps : rien à suivre.
            if ($fresh === null || connection_aborted()) {
                return;
            }

            if ($fresh->status->isTerminal()) {
                $this->event($fresh->status->value, $this->finalPayload($fresh));

                return;
            }

            $payload = $this->payload($fresh);

            if ($payload !== $last) {
                $this->event('progress', $payload);
                $last = $payload;
                $idle = 0;
            } elseif (++$idle >= $pingTicks) {
                $this->send(": ping\n\n");
                $idle = 0;
            }

            Sleep::for($interval)->seconds();
        }
    }

    /**
     * @return array{status: string, progress: ?float, speed: ?int, eta: ?int, error: ?string}
     */
    private function payload(Download $download): array
    {
        return [
            'status' => $download->status->value,
            'progress' => $download->progress,
            'speed' => $download->speed,
            'eta' => $download->eta,
            'error' => $download->error,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function finalPayload(Download $download): array
    {
        $payload = $this->payload($download);

        if ($download->status === DownloadStatus::Done) {
            $payload += [
                'downloadUrl' => route('downloads.file', $download),
                'fileName' => $download->file_name,
                'size' => $download->size,
            ];
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function event(string $name, array $data): void
    {
        $this->send("event: {$name}\ndata: ".json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n\n");
    }

    private function send(string $chunk): void
    {
        echo $chunk;

        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
    }
}
