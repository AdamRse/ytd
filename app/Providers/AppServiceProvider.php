<?php

namespace App\Providers;

use App\Services\YtDlp\YtDlp;
use App\Services\YtDlp\YtDlpContract;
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
        //
    }
}
