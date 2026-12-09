<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\YtDlp\YtDlpContract;
use App\Services\YtDlp\YtDlpException;
use App\Services\YtDlp\YtDlpVersion;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('ytd:update-ytdlp')]
#[Description('Met à jour le binaire yt-dlp (yt-dlp -U)')]
final class UpdateYtDlpCommand extends Command
{
    public function handle(YtDlpContract $ytDlp, YtDlpVersion $version): int
    {
        $before = $ytDlp->version();

        try {
            $ytDlp->selfUpdate();
        } catch (YtDlpException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $version->forget();
        }

        $after = $ytDlp->version();
        Log::info('yt-dlp update', ['before' => $before, 'after' => $after]);

        $this->info($before === $after
            ? __('ytd.update_command.up_to_date', ['version' => $after])
            : __('ytd.update_command.updated', ['before' => $before, 'after' => $after]));

        return self::SUCCESS;
    }
}
