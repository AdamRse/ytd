<?php

use Illuminate\Support\Facades\Schedule;

// Nettoyage des fichiers et lignes (SPEC §Cleanup).
Schedule::command('ytd:cleanup')->everyFifteenMinutes()->withoutOverlapping();

// Mise à jour quotidienne de yt-dlp, désactivable via YTD_YTDLP_AUTO_UPDATE (SPEC §YtDlpUpdate).
Schedule::command('ytd:update-ytdlp')
    ->dailyAt('04:00')
    ->timezone('Europe/Paris')
    ->withoutOverlapping()
    ->when(fn (): bool => (bool) config('ytd.ytdlp_auto_update'));
