<?php

namespace Milepost;

use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Milepost\Console\PruneCommand;
use Milepost\Console\ReconcileCommand;
use Milepost\Events\RunCancelled;
use Milepost\Events\RunCompleted;
use Milepost\Events\RunFailed;
use Milepost\Events\RunStalled;
use Milepost\Listeners\FailRunOnJobFailure;
use Milepost\Listeners\SendRunNotification;
use Milepost\Scheduling\TrackRunMacro;

class MilepostServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/milepost.php', 'milepost');

        $this->app->singleton(Milepost::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/milepost.php' => config_path('milepost.php'),
            ], 'milepost-config');

            $this->publishes([
                __DIR__.'/../database/migrations/create_milepost_tables.php.stub' => database_path(
                    'migrations/'.date('Y_m_d_His').'_create_milepost_tables.php'
                ),
            ], 'milepost-migrations');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/milepost'),
            ], 'milepost-views');

            $this->commands([PruneCommand::class, ReconcileCommand::class]);
        }

        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'milepost');

        Blade::componentNamespace('Milepost\\View\\Components', 'milepost');

        Event::listen(JobFailed::class, FailRunOnJobFailure::class);
        Event::listen(
            [RunCompleted::class, RunFailed::class, RunCancelled::class, RunStalled::class],
            SendRunNotification::class,
        );

        TrackRunMacro::register();
    }
}
