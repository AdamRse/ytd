<?php

use App\Http\Middleware\EnsureAccessGranted;
use App\Services\YtDlp\YtDlpContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Tests\Fakes\FakeYtDlp;
use Tests\TestCase;

// Jamais de vrai binaire en test : yt-dlp simulé par défaut (le pied de page lit sa version),
// et tout processus non simulé via Process::fake() fait échouer le test.
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        app()->instance(YtDlpContract::class, FakeYtDlp::withFixture());
        Process::preventStrayProcesses();
    })
    ->in('Feature');

// Tests unitaires : application démarrée (traductions, façades) mais sans base de données.
pest()->extend(TestCase::class)
    ->beforeEach(fn () => Process::preventStrayProcesses())
    ->in('Unit');

// Session autorisée par le mot de passe partagé.
function grantAccess(): TestCase
{
    return test()->withSession([EnsureAccessGranted::SESSION_KEY => true]);
}
