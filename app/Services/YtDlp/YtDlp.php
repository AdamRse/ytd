<?php

declare(strict_types=1);

namespace App\Services\YtDlp;

use Illuminate\Container\Attributes\Config;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

// Appels au binaire yt-dlp (argv uniquement, jamais de chaîne shell).
final class YtDlp implements YtDlpContract
{
    public const int PROBE_TIMEOUT = 60;

    // Intervalle de la boucle de téléchargement (lecture de sortie, annulation, timeout).
    public const int POLL_MILLISECONDS = 500;

    // Le processus est tué avant le job, pour que le worker ne laisse pas yt-dlp orphelin.
    public const int TIMEOUT_MARGIN = 30;

    public const int VERSION_TIMEOUT = 15;

    public const int UPDATE_TIMEOUT = 120;

    public function __construct(
        #[Config('ytd.ytdlp_bin')] private readonly string $binary,
        #[Config('ytd.job_timeout')] private readonly int $jobTimeout,
        private readonly ErrorMapper $errors,
    ) {}

    public function probe(string $url): ProbeResult
    {
        try {
            $result = Process::timeout(self::PROBE_TIMEOUT)
                ->run([$this->binary, '-J', '--no-playlist', '--no-warnings', '--', $url]);
        } catch (ProcessTimedOutException) {
            Log::warning('yt-dlp probe timeout', ['url' => $url]);

            throw new YtDlpException(__('ytd.errors.timeout'));
        }

        if ($result->failed()) {
            Log::warning('yt-dlp probe failed', [
                'url' => $url,
                'exit_code' => $result->exitCode(),
                'stderr' => $result->errorOutput(),
            ]);

            throw new YtDlpException($this->errors->message($result->errorOutput()));
        }

        $json = json_decode($result->output(), true);

        if (! is_array($json)) {
            Log::warning('yt-dlp probe returned invalid JSON', ['url' => $url, 'output' => mb_substr($result->output(), 0, 500)]);

            throw new YtDlpException(__('ytd.errors.unknown'));
        }

        if (($json['_type'] ?? 'video') === 'playlist') {
            throw new YtDlpException(__('ytd.errors.playlist'));
        }

        return ProbeResult::fromArray($json);
    }

    public function download(string $url, array $args, callable $onLine, callable $shouldStop): bool
    {
        $buffer = '';
        $stderr = '';

        $process = Process::timeout($this->downloadTimeout())->start(
            [$this->binary, ...$args, '--', $url],
            function (string $type, string $output) use (&$buffer, &$stderr, $onLine): void {
                if ($type === 'err') {
                    $stderr .= $output;

                    return;
                }

                $buffer .= $output;

                while (($pos = strpos($buffer, "\n")) !== false) {
                    $onLine(rtrim(substr($buffer, 0, $pos), "\r"));
                    $buffer = substr($buffer, $pos + 1);
                }
            },
        );

        try {
            while ($process->running()) {
                if ($shouldStop()) {
                    $process->stop();

                    return false;
                }

                $process->ensureNotTimedOut();
                Sleep::for(self::POLL_MILLISECONDS)->milliseconds();
            }
        } catch (ProcessTimedOutException) {
            $process->stop();
            Log::warning('yt-dlp download timeout', ['url' => $url]);

            throw new YtDlpException(__('ytd.errors.download_timeout'));
        }

        $result = $process->wait();

        if ($buffer !== '') {
            $onLine(rtrim($buffer, "\r"));
        }

        if ($result->failed()) {
            $stderr = $stderr !== '' ? $stderr : $result->errorOutput();

            Log::warning('yt-dlp download failed', [
                'url' => $url,
                'exit_code' => $result->exitCode(),
                'stderr' => $stderr,
            ]);

            throw new YtDlpException($this->errors->message($stderr, 'download_failed'));
        }

        return true;
    }

    public function version(): ?string
    {
        try {
            $result = Process::timeout(self::VERSION_TIMEOUT)->run([$this->binary, '--version']);
        } catch (ProcessTimedOutException) {
            return null;
        }

        $version = trim($result->output());

        return $result->successful() && $version !== '' ? $version : null;
    }

    public function selfUpdate(): string
    {
        try {
            $result = Process::timeout(self::UPDATE_TIMEOUT)->run([$this->binary, '-U']);
        } catch (ProcessTimedOutException) {
            Log::error('yt-dlp update timeout');

            throw new YtDlpException(__('ytd.update_command.failed'));
        }

        if ($result->failed()) {
            Log::error('yt-dlp update failed', [
                'exit_code' => $result->exitCode(),
                'output' => $result->output(),
                'stderr' => $result->errorOutput(),
            ]);

            throw new YtDlpException(__('ytd.update_command.failed'));
        }

        return trim($result->output());
    }

    private function downloadTimeout(): int
    {
        return max(self::PROBE_TIMEOUT, $this->jobTimeout - self::TIMEOUT_MARGIN);
    }
}
