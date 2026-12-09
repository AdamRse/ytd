<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Services\YtDlp\ProbeResult;
use App\Services\YtDlp\YtDlpContract;
use App\Services\YtDlp\YtDlpException;
use Closure;

// Double de YtDlp : renvoie une fixture JSON (tests/Fixtures/ytdlp) ou lève une erreur, sans réseau.
// download() rejoue des lignes scriptées et crée un fichier factice {base}.{ext} ('{file}' = son chemin).
final class FakeYtDlp implements YtDlpContract
{
    /** @var list<string> */
    public array $probedUrls = [];

    /** @var list<array{url: string, args: list<string>}> */
    public array $downloads = [];

    /** @var list<string|Closure> lignes ; une Closure est exécutée (ex. avancer le temps) */
    private array $lines = [
        '[youtube] Extracting URL',
        'YTDP 0 1000 NA NA NA',
        'YTDP 500 1000 NA 250.5 2',
        'YTDP 1000 1000 NA 250 0',
        '[Merger] Merging formats into "{file}"',
        'YTDF {file}',
    ];

    private int $fileSize = 1024;

    private string $extension = 'mp4';

    private ?string $downloadError = null;

    // Version renvoyée par version() ; selfUpdate() la remplace par $updatedVersion.
    public ?string $installedVersion = '2026.01.01';

    public ?string $updatedVersion = null;

    public bool $updateFails = false;

    public int $updateCalls = 0;

    private function __construct(
        private readonly ?string $fixture,
        private readonly ?string $error,
    ) {}

    public static function withFixture(string $name = 'youtube'): self
    {
        return new self($name, null);
    }

    public static function failing(string $message): self
    {
        return new self(null, $message);
    }

    /**
     * @return array<string, mixed>
     */
    public static function fixture(string $name): array
    {
        $json = file_get_contents(dirname(__DIR__).'/Fixtures/ytdlp/'.$name.'.json');

        return json_decode((string) $json, true, flags: JSON_THROW_ON_ERROR);
    }

    public function probe(string $url): ProbeResult
    {
        $this->probedUrls[] = $url;

        if ($this->error !== null) {
            throw new YtDlpException($this->error);
        }

        return ProbeResult::fromArray(self::fixture((string) $this->fixture));
    }

    /**
     * @param  list<string|Closure>  $lines
     */
    public function scriptDownload(array $lines, int $size = 1024, string $extension = 'mp4'): self
    {
        $this->lines = $lines;
        $this->fileSize = $size;
        $this->extension = $extension;

        return $this;
    }

    public function failDownload(string $message): self
    {
        $this->downloadError = $message;

        return $this;
    }

    public function download(string $url, array $args, callable $onLine, callable $shouldStop): bool
    {
        $this->downloads[] = ['url' => $url, 'args' => $args];
        $file = $args[array_search('-o', $args, true) + 1];
        $file = str_replace('%(ext)s', $this->extension, $file);

        // Fichier partiel, comme yt-dlp en cours de téléchargement.
        file_put_contents($file.'.part', 'partial');

        foreach ($this->lines as $line) {
            if ($shouldStop()) {
                return false;
            }

            if ($line instanceof Closure) {
                $line();

                continue;
            }

            $onLine(str_replace('{file}', $file, $line));
        }

        if ($this->downloadError !== null) {
            throw new YtDlpException($this->downloadError);
        }

        unlink($file.'.part');
        file_put_contents($file, str_repeat('x', $this->fileSize));

        return true;
    }

    public function version(): ?string
    {
        return $this->installedVersion;
    }

    public function selfUpdate(): string
    {
        $this->updateCalls++;

        if ($this->updateFails) {
            throw new YtDlpException(__('ytd.update_command.failed'));
        }

        if ($this->updatedVersion === null) {
            return 'yt-dlp is up to date (stable@'.$this->installedVersion.')';
        }

        $this->installedVersion = $this->updatedVersion;

        return 'Updated yt-dlp to stable@'.$this->updatedVersion;
    }
}
