<?php

namespace AriyaTech\DynamicUI\Http\Controllers;

use AriyaTech\DynamicUI\Concerns\RefreshesApp;
use AriyaTech\DynamicUI\enums\AppRefresh;
use AriyaTech\DynamicUI\Schemas\Platform\PlatformSettingsForm;
use AriyaTech\DynamicUI\Support\PlatformBrand;
use AriyaTech\DynamicUI\Support\PlatformSettingsSchema;
use AriyaTech\DynamicUI\Support\PlatformSettingsWriter;
use AriyaTech\DynamicUI\Support\ServerStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The platform settings screen's endpoints, registered by the service provider
 * when `dynamic-ui.platform_settings.enabled` is true (ALLOW_EDIT_PLATFORM_SETTING).
 *
 * The package owns the form, the validation and the save; the host owns only
 * the guard, through `dynamic-ui.platform_settings.middleware` / `.ability`.
 */
class PlatformSettingsController
{
    use RefreshesApp;

    /** GET {api_prefix}/ui-settings/form */
    public function form(): JsonResponse
    {
        $this->authorizeScreen();

        return response()->json([
            'data' => (new PlatformSettingsForm(
                submitUrl: route('dynamic-ui.platform-settings.update'),
                redirectTo: (string) config('dynamic-ui.platform_settings.path', '/ui-settings'),
            ))->build(),
        ]);
    }

    /** PUT|POST {api_prefix}/ui-settings */
    public function update(Request $request): JsonResponse
    {
        $this->authorizeScreen();

        $written = PlatformSettingsWriter::save($request->validate(PlatformSettingsWriter::rules()));

        // Re-fetch the brand only when this save touched it (§15). Saving the
        // contact email has no reason to repaint the app, and `refresh` is a
        // signal the frontend acts on, not a decoration.
        $brandChanged = (bool) array_filter($written, [PlatformSettingsSchema::class, 'isBrand']);

        return response()->json($this->withRefresh(
            ['message' => trans('dynamic-ui::platform.updated')],
            ...($brandChanged ? [AppRefresh::Platform] : []),
        ));
    }

    /**
     * GET {api_prefix}/ui-settings/server-status — the dashboard card's reading (§12.11).
     *
     * Behind the screen's own admin middleware: the brand payload is public, but what
     * the machine is doing is not. Switched off, it says so instead of measuring.
     */
    public function serverStatus(ServerStatus $status): JsonResponse
    {
        $this->authorizeScreen();

        if (PlatformBrand::serverStatusUrl() === null)
        {
            return response()->json(['enabled' => false]);
        }

        return response()->json(['enabled' => true, 'status' => $status->snapshot()]);
    }

    /**
     * GET {public_route} — the §11 brand. Unauthenticated on purpose: the login
     * screen has to be branded before a session exists.
     */
    public function platform(): JsonResponse
    {
        return response()->json(['platform' => PlatformBrand::current()->toArray()]);
    }

    private function authorizeScreen(): void
    {
        $ability = config('dynamic-ui.platform_settings.ability');

        if (is_string($ability) && $ability !== '' && Gate::denies($ability))
        {
            abort(403);
        }
    }
}
