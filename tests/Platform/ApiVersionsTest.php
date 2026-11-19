<?php

namespace AriyaTech\DynamicUI\Tests\Platform;

use AriyaTech\DynamicUI\Models\Platform\DynamicPlatform;
use AriyaTech\DynamicUI\Models\Platform\DynamicTheme;
use AriyaTech\DynamicUI\Support\ApiVersion;
use AriyaTech\DynamicUI\Support\PlatformBrand;
use AriyaTech\DynamicUI\Support\PlatformSettings;
use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

/**
 * The package's public API under /api/{version}: the platform brand (§11) and
 * dynamic pages (§10), with the pre-versioning paths kept as deprecated aliases.
 */
class ApiVersionsTest extends TestCase
{
    use RefreshDatabase;

    /** Read at boot by the provider, so set per test before the app starts. */
    private array $api = ['versions' => ['v1'], 'current' => 'v1', 'legacy_paths' => true];

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $app['config']->set('dynamic-ui.platform_settings.enabled', true);
        $app['config']->set('dynamic-ui.platform_settings.middleware', ['api']);
        $app['config']->set('dynamic-ui.api', $this->api);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
    }

    protected function tearDown(): void
    {
        PlatformBrand::flushExtenders();
        parent::tearDown();
    }

    public function test_the_platform_answers_under_its_version_and_names_it(): void
    {
        PlatformSettings::put('platform_name', 'Acme');

        $this->getJson('/api/v1/platform')
            ->assertOk()
            ->assertHeader('X-API-Version', 'v1')
            ->assertHeaderMissing('Deprecation')
            ->assertJsonPath('platform.name', 'Acme');
    }

    public function test_route_names_keep_pointing_at_the_first_version(): void
    {
        $this->assertStringEndsWith('/api/v1/platform', route('dynamic-ui.platform'));
        $this->assertStringEndsWith('/api/v1/dynamic-page', route('dynamic-ui.page'));
        $this->assertStringEndsWith('/api/v1/admin/ui-settings/form', route('dynamic-ui.platform-settings.form'));
    }

    public function test_the_old_path_still_answers_marked_deprecated(): void
    {
        $response = $this->getJson('/api/platform')->assertOk()
            ->assertHeader('Deprecation', 'true')
            ->assertHeader('X-API-Version', 'v1');

        $this->assertStringContainsString('/api/v1/platform>; rel="successor-version"', $response->headers->get('Link'));
        $this->getJson('/api/dynamic-page?path=/ui-settings')->assertOk()->assertHeader('Deprecation', 'true');
    }

    public function test_the_old_paths_can_be_switched_off(): void
    {
        $this->api['legacy_paths'] = false;
        $this->refreshApplication();

        $this->getJson('/api/platform')->assertNotFound();
        $this->getJson('/api/v1/platform')->assertOk();
    }

    public function test_a_second_version_is_mounted_beside_the_first(): void
    {
        $this->api = ['versions' => ['v1', 'v2'], 'current' => 'v2', 'legacy_paths' => true];
        $this->refreshApplication();

        $this->assertTrue(Route::has('v2.dynamic-ui.platform'));
        $this->getJson('/api/v2/platform')->assertOk()->assertHeader('X-API-Version', 'v2');
        $this->getJson('/api/v1/platform')->assertOk()->assertHeader('X-API-Version', 'v1');
        // The legacy path answers as the CURRENT version.
        $this->getJson('/api/platform')->assertHeader('X-API-Version', 'v2');
    }

    public function test_paths_map_after_the_api_segment(): void
    {
        $this->assertSame('/api/v3/platform', ApiVersion::path('/api/platform', 'v3'));
        $this->assertSame('/api/v1/admin/ui-settings', ApiVersion::path('api/admin/ui-settings', 'v1'));
        $this->assertSame('/v1/brand', ApiVersion::path('/brand', 'v1'));
    }

    public function test_a_host_can_finish_the_brand(): void
    {
        PlatformBrand::extend(fn (DynamicPlatform $p) => $p->theme ? null : $p->theme(DynamicTheme::make('#1e3a8a')));

        $this->getJson('/api/v1/platform')->assertOk()->assertJsonPath('platform.theme.primary', '#1e3a8a');
    }
}
