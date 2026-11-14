<?php

namespace AriyaTech\DynamicUI\Tests\Platform;

use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Sidebar\DynamicSidebar;
use AriyaTech\DynamicUI\Models\Sidebar\SidebarItem;
use AriyaTech\DynamicUI\Support\PlatformSettings;
use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/**
 * The platform settings screen behind ALLOW_EDIT_PLATFORM_SETTING.
 *
 * What matters most here is the OFF state: the flag defaults to false, and an
 * install that never sets it must gain no route, no resolver and no sidebar link.
 */
class PlatformSettingsTest extends TestCase
{
    use RefreshDatabase;

    /** Set per test BEFORE the app boots — the provider reads it at boot. */
    private bool $enabled = true;

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver'   => 'sqlite',
            'database' => ':memory:',
            'prefix'   => '',
        ]);

        $app['config']->set('dynamic-ui.platform_settings.enabled', $this->enabled);

        // No auth guard in a bare testbench app; the host supplies the real one.
        $app['config']->set('dynamic-ui.platform_settings.middleware', ['api']);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
    }

    public function test_it_registers_the_routes_and_resolver_when_enabled(): void
    {
        $this->assertTrue(Route::has('dynamic-ui.platform-settings.form'));
        $this->assertTrue(Route::has('dynamic-ui.platform-settings.update'));
        $this->assertTrue(Route::has('dynamic-ui.platform'));

        $page = $this->getJson('/api/dynamic-page?path=/ui-settings')
            ->assertOk()
            ->json('page');

        $this->assertSame('tabbed_form', $page['type']);
    }

    public function test_the_form_has_one_tab_per_group(): void
    {
        $tabs = $this->getJson('/api/admin/ui-settings/form')->assertOk()->json('data.tabs');

        $this->assertSame(['general', 'theme', 'branding', 'dashboard'], array_column($tabs, 'key'));
    }

    public function test_the_ui_theme_field_is_a_card_picker(): void
    {
        $form = $this->getJson('/api/admin/ui-settings/form')->assertOk()->json('data');

        $ui = $this->findField($form, 'settings[theme.ui]');
        $this->assertSame('ui-theme', $ui['display']);
        $this->assertSame(2, $ui['colSpan']);

        // Every card carries a line — the empty "default" option included.
        $options = $ui['allowedValues']['options'];
        $this->assertSame('', $options[0]['value']);
        foreach ($options as $option)
        {
            $this->assertNotEmpty($option['description'] ?? null, "no description for '{$option['value']}'");
        }

        // The colour preset stays a dropdown: no `display`, no descriptions.
        $preset = $this->findField($form, 'settings[theme.preset]');
        $this->assertArrayNotHasKey('display', $preset);
        // (Options in a form payload serialise from their public properties, so the
        // key is present as null rather than absent.)
        $this->assertNull($preset['allowedValues']['options'][1]['description'] ?? null);
    }

    /** The field named `$name` anywhere in a form payload. */
    private function findField(array $node, string $name): array
    {
        if (($node['name'] ?? null) === $name && isset($node['type']))
        {
            return $node;
        }
        foreach ($node as $child)
        {
            if (is_array($child) && ($found = $this->findFieldOrNull($child, $name)) !== null)
            {
                return $found;
            }
        }
        $this->fail("field {$name} not found");
    }

    private function findFieldOrNull(array $node, string $name): ?array
    {
        if (($node['name'] ?? null) === $name && isset($node['type']))
        {
            return $node;
        }
        foreach ($node as $child)
        {
            if (is_array($child) && ($found = $this->findFieldOrNull($child, $name)) !== null)
            {
                return $found;
            }
        }
        return null;
    }

    public function test_a_save_is_sparse_and_asks_for_a_brand_refresh(): void
    {
        $this->putJson('/api/admin/ui-settings', ['settings' => ['platform_name' => 'Acme']])
            ->assertOk()
            ->assertJsonPath('refresh', 'platform');

        // A second tab's save must not wipe the first tab's field.
        $this->putJson('/api/admin/ui-settings', ['settings' => ['contact_email' => 'a@b.co']])
            ->assertOk()
            ->assertJsonMissingPath('refresh');

        $this->assertSame('Acme', PlatformSettings::get('platform_name'));
        $this->assertSame('a@b.co', PlatformSettings::get('contact_email'));
    }

    public function test_the_brand_endpoint_reads_the_settings(): void
    {
        Storage::fake('public');

        $this->post('/api/admin/ui-settings', [
            'settings' => ['platform_name' => 'Acme', 'theme.preset' => 'blue'],
            'files'    => ['branding.logo' => UploadedFile::fake()->image('logo.png')],
        ])->assertOk();

        $platform = $this->getJson('/api/platform')->assertOk()->json('platform');

        $this->assertSame('Acme', $platform['name']);
        // Through the public disk's url() — absolute in a real install (APP_URL),
        // root-relative only under Storage::fake().
        $this->assertStringContainsString('/storage/dynamic-ui/platform/', $platform['icon']);
        $this->assertArrayHasKey('primary', $platform['theme']);
    }

    public function test_the_ui_theme_is_saved_and_served(): void
    {
        $this->putJson('/api/admin/ui-settings', ['settings' => ['theme.ui' => 'material']])
            ->assertOk()
            ->assertJsonPath('refresh', 'platform');

        $this->assertSame('material', $this->getJson('/api/platform')->json('platform.uiTheme'));

        // '' clears it, and an unset look is ABSENT from the payload (§11.3) —
        // the frontend's default applies.
        $this->putJson('/api/admin/ui-settings', ['settings' => ['theme.ui' => '']])->assertOk();

        $this->assertArrayNotHasKey('uiTheme', $this->getJson('/api/platform')->json('platform'));

        $this->putJson('/api/admin/ui-settings', ['settings' => ['theme.ui' => 'bootstrap']])
            ->assertUnprocessable();
    }

    public function test_unknown_presets_and_svg_uploads_are_rejected(): void
    {
        $this->putJson('/api/admin/ui-settings', ['settings' => ['theme.preset' => 'nope']])
            ->assertUnprocessable();

        $this->post('/api/admin/ui-settings', [
            'files' => ['branding.logo' => UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')],
        ], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_unknown_keys_are_not_stored(): void
    {
        $this->putJson('/api/admin/ui-settings', ['settings' => ['evil' => 'x']])->assertOk();

        $this->assertArrayNotHasKey('evil', PlatformSettings::all());
    }

    public function test_the_sidebar_gets_the_link_in_its_settings_group(): void
    {
        $sidebar = DynamicSidebar::make('Acme')->item(
            SidebarItem::make('', 'System', LucideIcons::Settings)->child(SidebarItem::make('/roles', 'Roles')),
        );

        $nav = $sidebar->toArray()['nav'];

        $this->assertCount(1, $nav);
        $this->assertSame(['/roles', '/ui-settings'], array_column($nav[0]['children'], 'to'));

        // Serialising must not mutate the host's objects.
        $this->assertCount(2, $sidebar->toArray()['nav'][0]['children']);
    }

    public function test_the_sidebar_gets_a_group_of_its_own_when_it_has_none(): void
    {
        $nav = DynamicSidebar::make('Acme')->item(SidebarItem::make('/home', 'Home'))->toArray()['nav'];

        $this->assertCount(2, $nav);
        $this->assertSame('/ui-settings', $nav[1]['children'][0]['to']);
    }

    public function test_a_host_link_to_the_same_path_is_not_duplicated(): void
    {
        $nav = DynamicSidebar::make('Acme')
            ->item(SidebarItem::make('https://admin.example.com/ui-settings', 'Mine'))
            ->toArray()['nav'];

        $this->assertCount(1, $nav);
    }

    public function test_account_sidebars_and_opted_out_sidebars_are_left_alone(): void
    {
        $this->assertSame([], DynamicSidebar::make('Acme')->variant('account')->toArray()['nav']);
        $this->assertSame([], DynamicSidebar::make('Acme')->withoutPlatformSettings()->toArray()['nav']);
    }

    public function test_nothing_is_registered_when_the_flag_is_off(): void
    {
        $this->enabled = false;
        $this->refreshApplication();

        $this->assertFalse(Route::has('dynamic-ui.platform-settings.form'));
        $this->assertFalse(Route::has('dynamic-ui.platform'));
        $this->assertSame([], config('dynamic-ui.pages.resolvers'));
        $this->assertSame([], DynamicSidebar::make('Acme')->toArray()['nav']);
    }
}
