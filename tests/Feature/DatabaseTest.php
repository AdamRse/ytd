<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

it('configures sqlite with wal and busy timeout', function () {
    expect(config('database.connections.sqlite.journal_mode'))->toBe('wal')
        ->and(config('database.connections.sqlite.busy_timeout'))->toBe(5000);
});

it('applies the pragmas on a file database', function () {
    // La base de test est en mémoire (pas de WAL possible) : on vérifie sur un fichier temporaire.
    $path = sys_get_temp_dir().'/ytd-'.uniqid().'.sqlite';
    touch($path);

    config(['database.connections.sqlite_file' => [
        ...config('database.connections.sqlite'),
        'url' => null,
        'database' => $path,
    ]]);

    try {
        $connection = DB::connection('sqlite_file');

        expect($connection->selectOne('PRAGMA journal_mode')->journal_mode)->toBe('wal')
            ->and($connection->selectOne('PRAGMA busy_timeout')->timeout)->toBe(5000);
    } finally {
        DB::purge('sqlite_file');
        foreach (['', '-wal', '-shm'] as $suffix) {
            @unlink($path.$suffix);
        }
    }
});
