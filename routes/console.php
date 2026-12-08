<?php

use Illuminate\Support\Facades\Schedule;

// Nettoyage des fichiers et lignes (SPEC §Cleanup).
Schedule::command('ytd:cleanup')->everyFifteenMinutes()->withoutOverlapping();
