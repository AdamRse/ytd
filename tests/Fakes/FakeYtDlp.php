<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Services\YtDlp\ProbeResult;
use App\Services\YtDlp\YtDlpContract;
use App\Services\YtDlp\YtDlpException;

// Double de YtDlp : renvoie une fixture JSON (tests/Fixtures/ytdlp) ou lève une erreur, sans réseau.
final class FakeYtDlp implements YtDlpContract
{
    /** @var list<string> */
    public array $probedUrls = [];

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
}
