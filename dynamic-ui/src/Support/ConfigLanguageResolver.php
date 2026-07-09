<?php

namespace AriyaTech\DynamicUI\Support;

use AriyaTech\DynamicUI\Contracts\LanguageResolver;

/**
 * Default {@see LanguageResolver}: reads the enabled/default languages from the
 * package config (`config/dynamic-ui.php`), falling back to the app locale. This
 * is what a host gets out of the box; override the binding to source languages
 * from a database or another service.
 */
class ConfigLanguageResolver implements LanguageResolver
{
    public function enabled(): array
    {
        $languages = (array) config('dynamic-ui.languages', []);

        return $languages !== [] ? array_values($languages) : [$this->appLocale()];
    }

    public function default(): ?string
    {
        return config('dynamic-ui.default_language') ?: $this->appLocale();
    }

    private function appLocale(): string
    {
        return (string) (config('app.locale') ?: 'en');
    }
}
