<?php

namespace AriyaTech\DynamicUI;

use AriyaTech\DynamicUI\Contracts\LanguageResolver;
use AriyaTech\DynamicUI\Support\ConfigLanguageResolver;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the DynamicUI toolkit with a host Laravel app.
 *
 * Auto-discovered via `extra.laravel.providers` in composer.json. Binds the
 * default {@see LanguageResolver} (config-backed) with `bindIf`, so a host can
 * bind its own resolver first and win. Publishes the package config.
 */
class DynamicUIServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/dynamic-ui.php', 'dynamic-ui');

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
    }
}
