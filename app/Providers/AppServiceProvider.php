<?php

namespace App\Providers;

use App\Events\SlaBreached;
use App\Events\SlaWarningReached;
use App\Listeners\NotifyAboutSla;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Services\SlaClock::class);
    }

    public function boot(): void
    {
        Event::listen(SlaWarningReached::class, [NotifyAboutSla::class, 'notify']);
        Event::listen(SlaBreached::class, [NotifyAboutSla::class, 'notify']);
    }
}
