<?php

namespace App\Providers;

use App\Services\RevenueService;
use App\Services\WeekService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(WeekService::class);
        $this->app->singleton(RevenueService::class);
    }

    public function boot(): void
    {
        Carbon::setLocale('fr');
        CarbonImmutable::setLocale('fr');
        Model::preventLazyLoading(false);
        Vite::prefetch(concurrency: 3);
    }
}
