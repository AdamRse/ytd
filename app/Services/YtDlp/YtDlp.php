<?php

declare(strict_types=1);

namespace App\Services\YtDlp;

use Illuminate\Container\Attributes\Config;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

// Appels au binaire yt-dlp (argv uniquement, jamais de chaîne shell).
final class YtDlp implements YtDlpContract
{
    public const int PROBE_TIMEOUT = 60;

    public function __construct(
        #[Config('ytd.ytdlp_bin')] private readonly string $binary,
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
}
