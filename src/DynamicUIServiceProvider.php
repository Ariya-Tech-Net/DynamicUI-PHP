<?php

namespace AriyaTech\DynamicUI;

use AriyaTech\DynamicUI\Support\ApiVersion;

use AriyaTech\DynamicUI\Console\Commands\BackupDatabaseToTelegram;
use AriyaTech\DynamicUI\Console\Commands\CheckTicketSla;
use AriyaTech\DynamicUI\Console\Commands\GenerateEncryptionKeys;
use AriyaTech\DynamicUI\Console\Commands\ImportLegacyTickets;
use AriyaTech\DynamicUI\Support\Tickets\TicketSla;
use AriyaTech\DynamicUI\Contracts\LanguageResolver;
use AriyaTech\DynamicUI\Contracts\PageResolver;
use AriyaTech\DynamicUI\Contracts\SpeechTranscriber;
use AriyaTech\DynamicUI\Contracts\TicketRelatedResolver;
use AriyaTech\DynamicUI\Http\Controllers\VoiceTranscriptionController;
use AriyaTech\DynamicUI\Http\Controllers\DynamicPageController;
use AriyaTech\DynamicUI\Http\Controllers\PlatformSettingsController;
use AriyaTech\DynamicUI\Http\Middleware\EncryptedPayloads;
use AriyaTech\DynamicUI\Schemas\Platform\PlatformSettingsPages;
use AriyaTech\DynamicUI\Schemas\Tickets\TicketPages;
use AriyaTech\DynamicUI\Support\ConfigLanguageResolver;
use AriyaTech\DynamicUI\Support\ConfigPageResolver;
use AriyaTech\DynamicUI\Models\Backup\BackupSetting;
use AriyaTech\DynamicUI\Support\Tickets\ConfigTicketRelatedResolver;
use AriyaTech\DynamicUI\Support\Tickets\TicketPortal;
use AriyaTech\DynamicUI\Support\Tickets\TicketRoutes;
use AriyaTech\DynamicUI\Support\Voice\GoogleSpeechTranscriber;
use AriyaTech\DynamicUI\Support\Voice\NullTranscriber;
use AriyaTech\DynamicUI\Support\Voice\OpenAiTranscriber;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Middleware\HandleCors;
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

        // Tickets (§16): what an owner may link a ticket to, and server-side speech
        // recognition. Both `bindIf`, so a host's own binding wins.
        $this->app->bindIf(TicketRelatedResolver::class, ConfigTicketRelatedResolver::class);

        // Resolved per call, not at register time: the driver is config, and a test
        // or a tenant switch can change it after the provider has run.
        $this->app->bindIf(SpeechTranscriber::class, fn () => match (config('dynamic-ui.voice.driver')) {
            'openai' => new OpenAiTranscriber(),
            'google' => new GoogleSpeechTranscriber(),
            default  => new NullTranscriber(),
        });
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

        $this->registerEncryptedPayloads();
        $this->registerDynamicPageRoute();
        $this->registerPlatformSettings();
        $this->registerTickets();
        $this->registerVoiceRoute();

        if ($this->app->runningInConsole())
        {
            $this->commands([
                BackupDatabaseToTelegram::class,
                CheckTicketSla::class,
                GenerateEncryptionKeys::class,
                ImportLegacyTickets::class,
            ]);

            $this->scheduleBackup();
            $this->scheduleTicketSla();
        }
    }

    /**
     * Install the payload encryption middleware (§17), only when a key is set: an app
     * with no key does not gain even a no-op in its middleware stack.
     *
     * Global rather than on the `api` group, so it runs before TrimStrings and friends
     * and they clean plaintext instead of an envelope. See EncryptedPayloads.
     *
     * Directly AFTER HandleCors, not first: a preflight must be answered without reaching
     * this, and this middleware's own 400 needs CORS headers, or a browser reports it as
     * a network failure instead of letting the app read it.
     */
    private function registerEncryptedPayloads(): void
    {
        if (blank(config('dynamic-ui.encryption.private_key')) ||! $this->app->bound(HttpKernel::class))
        {
            return;
        }

        $kernel = $this->app->make(HttpKernel::class);

        // Not on the contract, only on the framework's Kernel.
        if (! method_exists($kernel, 'prependMiddleware'))
        {
            return;
        }

        // setGlobalMiddleware() does not exist on Laravel 10, and a host may have removed
        // HandleCors. Either way prepending is still correct for everything but CORS,
        // and the middleware itself skips a preflight.
        $global = $kernel->getGlobalMiddleware();
        $cors = array_search(HandleCors::class, $global, true);

        if ($cors === false || ! method_exists($kernel, 'setGlobalMiddleware'))
        {
            $kernel->prependMiddleware(EncryptedPayloads::class);

            return;
        }

        array_splice($global, $cors + 1, 0, [EncryptedPayloads::class]);
        $kernel->setGlobalMiddleware($global);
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

        // Once per API version (/api/v1/dynamic-page), plus the legacy path.
        ApiVersion::mount(function (\Closure $path, string $names, array $versioning): void
        {
            Route::middleware([...(array) config('dynamic-ui.pages.middleware', ['api']), ...$versioning])
                ->get(
                    $path((string) config('dynamic-ui.pages.route', '/api/dynamic-page')),
                    DynamicPageController::class,
                )
                ->name($names . 'dynamic-ui.page');
        });
    }

    /**
     * Wire up the platform settings screen when ALLOW_EDIT_PLATFORM_SETTING is on:
     * its admin API, the public §11 brand endpoint, and a dynamic-page resolver so
     * the frontend's catch-all can render it. The sidebar link is added by
     * DynamicSidebar itself, since the host builds that per request.
     *
     * The HOST WINS every overlap, so turning the flag on in an app that already
     * wrote this screen by hand changes nothing it had:
     *
     *   - a resolver it registered for the same path is kept;
     *   - its own `/api/platform` route, registered after this provider (module
     *     and app route files are), replaces this one — Laravel keeps the last
     *     route registered for a method + URI.
     */
    private function registerPlatformSettings(): void
    {
        if (! config('dynamic-ui.platform_settings.enabled', false))
        {
            return;
        }

        $path = trim((string) config('dynamic-ui.platform_settings.path', '/ui-settings'), '/');
        $resolvers = (array) config('dynamic-ui.pages.resolvers', []);

        $taken = array_filter(array_keys($resolvers), static fn ($pattern) => trim((string) $pattern, '/') === $path);

        if ($path !== '' && ! $taken)
        {
            // PREPENDED: patterns match in declaration order, and a host's
            // `{slug}` catch-all placed anywhere above would otherwise capture it.
            config(['dynamic-ui.pages.resolvers' => [$path => [PlatformSettingsPages::class, 'index']] + $resolvers]);
        }

        if (! class_exists(Route::class))
        {
            return;
        }

        $prefix = '/' . trim((string) config('dynamic-ui.platform_settings.api_prefix', '/api/admin'), '/');
        $public = config('dynamic-ui.platform_settings.public_route', '/api/platform');

        // Once per API version (/api/v1/admin/ui-settings, /api/v1/platform),
        // plus the legacy paths — see ApiVersion.
        ApiVersion::mount(function (\Closure $path, string $names, array $versioning) use ($prefix, $public): void
        {
            Route::middleware([...(array) config('dynamic-ui.platform_settings.middleware', ['api', 'auth']), ...$versioning])
                ->prefix($path($prefix))
                ->group(function () use ($names): void
                {
                    Route::get('ui-settings/form', [PlatformSettingsController::class, 'form'])
                        ->name($names . 'dynamic-ui.platform-settings.form');

                    // POST as well as PUT: a form carrying files is sent as multipart,
                    // which PHP only parses on POST (Laravel reads `_method` from it).
                    Route::match(['put', 'post'], 'ui-settings', [PlatformSettingsController::class, 'update'])
                        ->name($names . 'dynamic-ui.platform-settings.update');

                    // The dashboard's server-status card (§12.11); answers `enabled: false`
                    // while the screen's switch is off.
                    Route::get('ui-settings/server-status', [PlatformSettingsController::class, 'serverStatus'])
                        ->name($names . 'dynamic-ui.server-status');
                });

            if (is_string($public) && trim($public) !== '')
            {
                Route::middleware(['api', ...$versioning])
                    ->get($path($public), [PlatformSettingsController::class, 'platform'])
                    ->name($names . 'dynamic-ui.platform');
            }
        });
    }

    /**
     * Mount the ticket portals (§16) when `dynamic-ui.tickets.enabled` is on, and
     * the agent inbox's dynamic-page resolver when an agent portal exists.
     *
     * Same "the host wins" rule as the platform settings: a resolver the host
     * already registered for the inbox path is kept.
     */
    private function registerTickets(): void
    {
        if (! config('dynamic-ui.tickets.enabled', false))
        {
            return;
        }

        $path = trim((string) config('dynamic-ui.tickets.page.path', '/tickets'), '/');
        $resolvers = (array) config('dynamic-ui.pages.resolvers', []);
        $taken = array_filter(array_keys($resolvers), static fn ($pattern) => trim((string) $pattern, '/') === $path);

        if ($path !== '' && ! $taken && TicketPortal::defaultAgent())
        {
            config(['dynamic-ui.pages.resolvers' => [$path => [TicketPages::class, 'index']] + $resolvers]);
        }

        if (class_exists(Route::class))
        {
            TicketRoutes::register();
        }
    }

    /**
     * The standalone transcribe endpoint for voice input on ANY dynamic form —
     * only when `dynamic-ui.voice.route` is set. The ticket portals mount their own
     * copy behind their own guard, so tickets never need this one.
     */
    private function registerVoiceRoute(): void
    {
        $route = config('dynamic-ui.voice.route');

        if (! is_string($route) || trim($route) === '' || ! class_exists(Route::class))
        {
            return;
        }

        ApiVersion::mount(function (\Closure $path, string $names, array $versioning) use ($route): void
        {
            Route::middleware([...(array) config('dynamic-ui.voice.middleware', ['api', 'auth']), ...TicketRoutes::throttle(), ...$versioning])
                ->post($path($route), VoiceTranscriptionController::class)
                ->name($names . 'dynamic-ui.voice.transcribe');
        });
    }

    /**
     * Every 15 minutes, announce SLA breaches (TicketSlaBreached) — only when
     * tickets AND their SLA are on. Read inside booted() like the backup schedule.
     */
    private function scheduleTicketSla(): void
    {
        $this->app->booted(function (): void
        {
            if (! config('dynamic-ui.tickets.enabled', false) || ! TicketSla::enabled())
            {
                return;
            }

            $this->app->make(Schedule::class)
                ->command('dynamic-ui:tickets-sla')
                ->everyFifteenMinutes()
                ->withoutOverlapping();
        });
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
