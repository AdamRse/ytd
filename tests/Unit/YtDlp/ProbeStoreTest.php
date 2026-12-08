<?php

declare(strict_types=1);

use App\Services\YtDlp\ProbeResult;
use App\Services\YtDlp\ProbeStore;
use Illuminate\Support\Str;
use Tests\Fakes\FakeYtDlp;

it('stores a probe under an ulid token', function () {
    $store = new ProbeStore;
    $probe = ProbeResult::fromArray(FakeYtDlp::fixture('youtube'));

    $token = $store->put($probe);

    expect(Str::isUlid($token))->toBeTrue()
        ->and($store->get($token))->toEqual($probe);
});

it('returns null for an unknown token', function () {
    expect((new ProbeStore)->get((string) Str::ulid()))->toBeNull();
});

it('expires after the ttl', function () {
    $store = new ProbeStore;
    $token = $store->put(ProbeResult::fromArray(FakeYtDlp::fixture('youtube')));

    $this->travel(ProbeStore::TTL_MINUTES)->minutes();
    $this->travel(1)->seconds();

    expect($store->get($token))->toBeNull();
});
