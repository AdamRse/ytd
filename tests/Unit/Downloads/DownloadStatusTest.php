<?php

declare(strict_types=1);

use App\Enums\DownloadStatus;

it('knows which statuses are terminal', function (DownloadStatus $status, bool $terminal) {
    expect($status->isTerminal())->toBe($terminal);
})->with([
    [DownloadStatus::Queued, false],
    [DownloadStatus::Running, false],
    [DownloadStatus::Processing, false],
    [DownloadStatus::Done, true],
    [DownloadStatus::Failed, true],
    [DownloadStatus::Cancelled, true],
]);

it('lists active statuses', function () {
    expect(DownloadStatus::active())
        ->toBe([DownloadStatus::Queued, DownloadStatus::Running, DownloadStatus::Processing]);
});
