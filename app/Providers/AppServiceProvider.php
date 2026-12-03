<?php

namespace App\Providers;

use App\Native\SeriesTheme;
use App\Native\WearsSeriesColour;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Native\Mobile\Events\Screen\ScreenMounted;
use Native\Mobile\Events\Screen\ScreenResumed;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // A series' colour stays on its own screens: any other screen brings back the sakura.
        Event::listen([ScreenMounted::class, ScreenResumed::class], function (ScreenMounted|ScreenResumed $event) {
            if (! is_a($event->component, WearsSeriesColour::class, true)) {
                SeriesTheme::reset();
            }
        });
    }
}
