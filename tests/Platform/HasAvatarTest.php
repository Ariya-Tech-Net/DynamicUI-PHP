<?php

namespace AriyaTech\DynamicUI\Tests\Platform;

use AriyaTech\DynamicUI\Concerns\HasAvatar;
use AriyaTech\DynamicUI\Support\PlatformSettings;
use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Initials avatars take the platform's colour: the ui-settings palette, then the
 * host's `dynamic-ui.avatar_color`, then the default panel indigo — and whatever the
 * source, only a validated hex reaches the SVG.
 */
class HasAvatarTest extends TestCase
{
    use RefreshDatabase;

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver'   => 'sqlite',
            'database' => ':memory:',
            'prefix'   => '',
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
    }

    private function avatar(?string $stored, ?string $name): string
    {
        return (new class {
            use HasAvatar;

            public function make(?string $stored, ?string $name): string
            {
                return $this->avatarUrl($stored, $name);
            }
        })->make($stored, $name);
    }

    private function svg(string $dataUri): string
    {
        return base64_decode(substr($dataUri, strlen('data:image/svg+xml;base64,')));
    }

    public function test_a_stored_url_is_returned_as_is(): void
    {
        $this->assertSame('https://cdn.example/a.png', $this->avatar('https://cdn.example/a.png', 'Ann Lee'));
    }

    public function test_initials_use_the_default_panel_colour_without_any_setting(): void
    {
        $svg = $this->svg($this->avatar(null, 'ann lee'));

        $this->assertStringContainsString('fill="#4f46e5"', $svg);
        $this->assertStringContainsString('>AL</text>', $svg);
    }

    public function test_the_configured_host_colour_is_used_when_no_palette_is_picked(): void
    {
        config(['dynamic-ui.avatar_color' => '#F04888']);

        $this->assertStringContainsString('fill="#F04888"', $this->svg($this->avatar(null, 'Ann')));
    }

    public function test_the_ui_settings_palette_wins_over_the_host_colour(): void
    {
        config(['dynamic-ui.avatar_color' => '#F04888']);
        PlatformSettings::put('theme.preset', 'emerald');

        $svg = $this->svg($this->avatar(null, 'Ann'));
        $this->assertStringNotContainsString('#F04888', $svg);
        $this->assertMatchesRegularExpression('/fill="#[0-9a-fA-F]{6}"/', $svg);
    }

    public function test_an_invalid_colour_never_reaches_the_svg(): void
    {
        config(['dynamic-ui.avatar_color' => '"/><script>alert(1)</script>']);

        $svg = $this->svg($this->avatar(null, 'Ann'));
        $this->assertStringNotContainsString('<script', $svg);
        $this->assertStringContainsString('fill="#4f46e5"', $svg);
    }
}
