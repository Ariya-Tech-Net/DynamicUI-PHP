<?php

namespace AriyaTech\DynamicUI;

use AriyaTech\DynamicUI\Console\Commands\BackupDatabaseToTelegram;
use AriyaTech\DynamicUI\Contracts\LanguageResolver;
use AriyaTech\DynamicUI\Contracts\PageResolver;
use AriyaTech\DynamicUI\Http\Controllers\DynamicPageController;
use AriyaTech\DynamicUI\Support\ConfigLanguageResolver;
use AriyaTech\DynamicUI\Support\ConfigPageResolver;
use AriyaTech\DynamicUI\Models\Backup\BackupSetting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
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

        // Same deal for dynamic-page resolution (§10): an app whose routes live in
        // the database binds its own resolver and keeps it.
        $this->app->bindIf(PageResolver::class, ConfigPageResolver::class);
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/dynamic-ui.php' => function_exists('config_path')
                ? config_path('dynamic-ui.php')
                : base_path('config/dynamic-ui.php'),
        ], 'dynamic-ui-config');

        // The package's own strings (the backup settings screen). Registered under
        // the `dynamic-ui::` namespace, and publishable so a host can reword them
        // without forking the package.
        $this->loadTranslationsFrom(__DIR__ . '/../lang', 'dynamic-ui');

        $this->publishes([
            __DIR__ . '/../lang' => function_exists('lang_path')
                ? lang_path('vendor/dynamic-ui')
                : base_path('lang/vendor/dynamic-ui'),
        ], 'dynamic-ui-lang');

        // The backup settings tables. LOADED, not published: they are the
        // package's own state, not a starting point for the host to edit, and a
        // copy in the host's migrations folder would drift the moment the package
        // changed a column. Publishing is still offered under a separate tag for
        // anyone who has to review migrations before they run.
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        $this->publishes([
            __DIR__ . '/../database/migrations' => function_exists('database_path')
                ? database_path('migrations')
                : base_path('database/migrations'),
        ], 'dynamic-ui-migrations');

        $this->registerDynamicPageRoute();

        if ($this->app->runningInConsole())
        {
            $this->commands([
                BackupDatabaseToTelegram::class,
            ]);

            $this->scheduleBackup();
        }
    }

    /**
     * Register the dynamic-page resolve endpoint (§10) — the one URL the frontend's
     * catch-all route calls to ask "what page is this?".
     *
     * Registered by default, but INERT by default too: the shipped resolver registry
     * is empty, so every request 404s until a host adds patterns. That is deliberate —
     * installing the package gains one harmless route rather than changing how any
     * existing URL behaves. Set `dynamic-ui.pages.enabled = false` to skip it
     * entirely, or point a route of your own at DynamicPageController when you want a
     * different URL or middleware stack.
     */
    private function registerDynamicPageRoute(): void
    {
        if (! config('dynamic-ui.pages.enabled', true))
        {
            return;
        }

        // Guarded because this provider also boots in contexts with no HTTP kernel
        // bound (a bare container in tests, some console tooling), where the facade
        // would throw rather than simply have nothing to register against.
        if (! class_exists(Route::class))
        {
            return;
        }

        Route::middleware((array) config('dynamic-ui.pages.middleware', ['api']))
            ->get(
                (string) config('dynamic-ui.pages.route', '/api/dynamic-page'),
                DynamicPageController::class,
            )
            ->name('dynamic-ui.page');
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
        $this->app->booted(function (): void
        {
            // Read INSIDE booted(), not before it. The settings live in the
            // database now, and this method runs on every console command --
            // including `migrate`, on the run that creates the very table it is
            // asking about. BackupSetting::current() degrades to config when the
            // table is missing, but it still needs a booted container to try.
            $settings = BackupSetting::current();

            if (! $settings->enabled())
            {
                return;
            }

            $schedule = $this->app->make(Schedule::class);

            /*
             * ONE scheduled entry per expression, not one overall.
             *
             * A cron has a single minute field, so 02:30 and 19:00 cannot share
             * an expression. BackupSetting groups the chosen times by minute --
             * which collapses the common all-on-the-hour case to a single entry --
             * and each group is registered separately.
             *
             * An install that has set no times falls back to the configured cron's
             * own slot, so it keeps the 03:17 it already had rather than being
             * silently moved.
             */
            foreach ($settings->cronExpressions() as $expression)
            {
                $schedule->command('dynamic-ui:backup-telegram')
                    ->cron($expression)
                    ->withoutOverlapping()
                    ->runInBackground();
            }
        });
    }
}
