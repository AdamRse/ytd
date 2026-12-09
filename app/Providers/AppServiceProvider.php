<?php

namespace App\Providers;

use App\Http\Middleware\EnsureAccessGranted;
use App\Services\YtDlp\YtDlp;
use App\Services\YtDlp\YtDlpContract;
use App\Services\YtDlp\YtDlpVersion;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(YtDlpContract::class, YtDlp::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Version de yt-dlp dans le pied de page, seulement pour une session autorisée.
        View::composer('layouts.app', function ($view): void {
            $granted = session(EnsureAccessGranted::SESSION_KEY) === true;
            $view->with('ytdlpVersion', $granted ? app(YtDlpVersion::class)->current() : null);
        });
    }
}
