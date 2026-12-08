<?php

namespace AriyaTech\DynamicUI\Tests\Platform;

use AriyaTech\DynamicUI\Contracts\PlatformSettingsExtension;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Form\Inputs\DynamicInput;
use AriyaTech\DynamicUI\Support\PlatformSettings;
use AriyaTech\DynamicUI\Support\PlatformSettingsSchema;
use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * A host's own settings on the ui-settings screen (§11.13): merged into one of the
 * package's tabs, or a tab of their own — validated by the host's rules, saved to
 * the host's store, never to the package's.
 */
class PlatformSettingsExtensionTest extends TestCase
{
    use RefreshDatabase;

    private FakeHostSettings $host;

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $app['config']->set('dynamic-ui.platform_settings.enabled', true);
        $app['config']->set('dynamic-ui.platform_settings.middleware', ['api']);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
    }

    protected function setUp(): void
    {
        parent::setUp();

        PlatformSettingsSchema::extend($this->host = new FakeHostSettings());
    }

    protected function tearDown(): void
    {
        PlatformSettingsSchema::flushExtensions();

        parent::tearDown();
    }

    public function test_host_fields_merge_into_a_package_tab_and_new_groups_follow(): void
    {
        $tabs = $this->getJson('/api/admin/ui-settings/form')->assertOk()->json('data.tabs');

        $this->assertSame(['general', 'theme', 'branding', 'dashboard', 'home'], array_column($tabs, 'key'));

        $theme = json_encode($tabs[1]);
        $this->assertStringContainsString('settings[theme.preset]', $theme);
        $this->assertStringContainsString('settings[theme.font]', $theme);

        $this->assertStringContainsString('settings[home.title]', json_encode($tabs[4]));
    }

    public function test_every_tab_posts_to_the_package_endpoint(): void
    {
        $json = json_encode($this->getJson('/api/admin/ui-settings/form')->json('data.tabs'));

        $this->assertStringNotContainsString('host-endpoint', $json);
    }

    public function test_host_keys_go_to_the_host_and_the_package_keeps_its_own(): void
    {
        $this->putJson('/api/admin/ui-settings', ['settings' => ['theme.preset' => '', 'theme.font' => 'cairo', 'home.title' => 'Hi']])
            ->assertOk()
            ->assertJsonPath('refresh', 'platform');

        $this->assertSame(['theme.font' => 'cairo', 'home.title' => 'Hi'], $this->host->stored);
        $this->assertNull(PlatformSettings::get('theme.font'));
        $this->assertNull(PlatformSettings::get('home.title'));
    }

    public function test_host_rules_are_enforced(): void
    {
        $this->putJson('/api/admin/ui-settings', ['settings' => ['theme.font' => 'comic-sans']])
            ->assertStatus(422);

        $this->assertSame([], $this->host->stored);
    }

    public function test_a_host_key_that_is_not_brand_asks_for_no_refresh(): void
    {
        $this->putJson('/api/admin/ui-settings', ['settings' => ['home.title' => 'Hi']])
            ->assertOk()
            ->assertJsonMissingPath('refresh');
    }
}

class FakeHostSettings implements PlatformSettingsExtension
{
    /** @var array<string, mixed> */
    public array $stored = [];

    public function tabs(): array
    {
        return [
            ['group' => 'theme', 'fields' => [DynamicInput::text('settings[theme.font]', 'Font')->optional()]],
            ['group' => 'home', 'label' => 'Home page', 'icon' => LucideIcons::Home, 'fields' => [DynamicInput::text('settings[home.title]', 'Title')->optional()]],
        ];
    }

    public function rules(): array
    {
        return [
            'settings.theme\.font' => ['nullable', 'in:cairo,tajawal'],
            'settings.home\.title' => ['nullable', 'string', 'max:50'],
        ];
    }

    public function save(array $settings, array $files): array
    {
        $mine = array_intersect_key($settings, array_flip(['theme.font', 'home.title']));
        $this->stored = $mine + $this->stored;

        return array_keys($mine);
    }

    public function isBrand(string $key): bool
    {
        return $key === 'theme.font';
    }
}
