<?php

namespace AriyaTech\DynamicUI\Schemas\Platform;

use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use Illuminate\Support\Facades\Gate;

/**
 * §10 resolver for the platform settings screen — registered by the service
 * provider under `dynamic-ui.platform_settings.path` when the screen is on.
 */
class PlatformSettingsPages
{
    public function index(): ?DynamicPage
    {
        // Declining (null → 404) rather than describing a form whose save the API
        // would refuse. The resolve route's own middleware is the host's choice
        // and may be looser than this screen's.
        $ability = config('dynamic-ui.platform_settings.ability');

        if (is_string($ability) && $ability !== '' && Gate::denies($ability))
        {
            return null;
        }

        return DynamicPage::tabbedForm(
            (new PlatformSettingsForm(
                submitUrl: route('dynamic-ui.platform-settings.update'),
                redirectTo: (string) config('dynamic-ui.platform_settings.path', '/platform-settings'),
            ))->build(),
        )
            ->title(trans('dynamic-ui::platform.title'))
            ->icon(LucideIcons::SlidersHorizontal)
            ->layout(config('dynamic-ui.platform_settings.layout') ?: null);
    }
}
