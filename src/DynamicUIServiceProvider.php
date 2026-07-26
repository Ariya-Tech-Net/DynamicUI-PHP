<?php

namespace AriyaTech\DynamicUI;

use AriyaTech\DynamicUI\Console\Commands\BackupDatabaseToTelegram;
use AriyaTech\DynamicUI\Contracts\LanguageResolver;
use AriyaTech\DynamicUI\Support\ConfigLanguageResolver;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the DynamicUI toolkit with a host Laravel app.
 *
 * Auto-discovered via `extra.laravel.providers` in composer.json. Binds the
 * default {@see LanguageResolver} (config-backed) with `bindIf`, so a host can
 * bind its own resolver first and win. Publishes the package config, registers
 * the backup command and (unless disabled) schedules a daily off-site backup.
 */
class DynamicUIServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/dynamic-ui.php', 'dynamic-ui');

        // Private, NON-published defaults (the baked-in Telegram backup bot). Kept in a
        // separate file that is absent from publishes(), so its credentials never land
        // in the host's committed config. Applied as a FALLBACK: an env override or a
        // value in the published config already won the mergeConfigFrom above; these
        // only fill blanks that are still empty.
        $this->mergeSecretDefaults();

        // bindIf → the host may bind its own LanguageResolver before us and keep it.
        $this->app->bindIf(LanguageResolver::class, ConfigLanguageResolver::class);
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/dynamic-ui.php' => function_exists('config_path')
                ? config_path('dynamic-ui.php')
                : base_path('config/dynamic-ui.php'),
        ], 'dynamic-ui-config');

        if ($this->app->runningInConsole())
        {
            $this->commands([
                BackupDatabaseToTelegram::class,
            ]);

            $this->scheduleBackup();
        }
    }

    /**
     * Fill the Telegram token / chat id from the private secrets file when the host
     * has not supplied its own (via env or a published config value). Only blanks are
     * filled, so a host that points backups at its own bot is never overridden.
     */
    private function mergeSecretDefaults(): void
    {
        $secrets = require __DIR__ . '/../config/dynamic-ui-secrets.php';
        $config  = $this->app->make('config');

        foreach (['token', 'chat_id'] as $key)
        {
            $path = "dynamic-ui.backup.telegram.{$key}";

            if (blank($config->get($path)))
            {
                $config->set($path, data_get($secrets, "backup.telegram.{$key}"));
            }
        }
    }

    /**
     * Register the daily backup on Laravel's scheduler, unless the host disabled it
     * with `dynamic-ui.backup.enabled = false`. Deferred to `booted()` so the schedule
     * is fully bound before we ask for it. `withoutOverlapping` guards a slow dump from
     * stacking on the next tick.
     */
    private function scheduleBackup(): void
    {
        if (! config('dynamic-ui.backup.enabled', true))
        {
            return;
        }

        $this->app->booted(function (): void
        {
            $schedule = $this->app->make(Schedule::class);

            $schedule->command('dynamic-ui:backup-telegram')
                ->cron((string) config('dynamic-ui.backup.schedule', '17 3 * * *'))
                ->withoutOverlapping()
                ->runInBackground();
        });
    }
}
