<?php

declare(strict_types=1);

namespace App\Services\YtDlp;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

// Conserve un probe en cache sous un token, pour démarrer le téléchargement sans re-probe (SPEC §Probe).
final class ProbeStore
{
    public const int TTL_MINUTES = 15;

    public function put(ProbeResult $probe): string
    {
        $token = (string) Str::ulid();

        Cache::put($this->key($token), $probe, now()->addMinutes(self::TTL_MINUTES));

        return $token;
    }

    public function get(string $token): ?ProbeResult
    {
        $probe = Cache::get($this->key($token));

        return $probe instanceof ProbeResult ? $probe : null;
    }

    private function key(string $token): string
    {
        return 'probe:'.$token;
    }
}
