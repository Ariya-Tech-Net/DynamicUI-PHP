<?php

namespace AriyaTech\DynamicUI\Tests\Serialization;

use AriyaTech\DynamicUI\Models\Platform\DynamicPlatform;
use AriyaTech\DynamicUI\Models\Platform\DynamicTheme;
use AriyaTech\DynamicUI\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * The platform payload (§11).
 *
 * The contract that actually matters here is **absence**: the frontend emits a CSS
 * declaration only for a shade that arrived, so that the stylesheet's own
 * `var(--dui-primary, …)` fallback can resolve. An unset shade must therefore be absent
 * from the JSON, not present-and-empty — `--dui-primary: ;` makes `var()` substitute
 * empty and the colour resolves to `unset` rather than to the fallback.
 */
class DynamicPlatformTest extends TestCase
{
    #[Test]
    public function an_unset_shade_is_absent_rather_than_empty(): void
    {
        $theme = DynamicTheme::make('#f04888')->toArray();

        $this->assertSame('#f04888', $theme['primary']);
        $this->assertArrayNotHasKey('primaryLight', $theme);
        $this->assertArrayNotHasKey('primaryDark', $theme);
        $this->assertArrayNotHasKey('dark', $theme);
    }

    #[Test]
    public function black_survives_serialisation(): void
    {
        // #000000 is an ordinary brand colour and is not falsy-safe: a bare
        // array_filter() would drop it, and the frontend would silently fall back to
        // the built-in gold on a black-branded tenant.
        $theme = DynamicTheme::make('#000000')->light('#000')->deep('#000000')->toArray();

        $this->assertSame('#000000', $theme['primary']);
        $this->assertSame('#000', $theme['primaryLight']);
        $this->assertSame('#000000', $theme['primaryDark']);
    }

    #[Test]
    public function dark_mode_shades_nest_under_their_own_key(): void
    {
        $theme = DynamicTheme::make('#f04888')
            ->dark(DynamicTheme::make('#ff6aa4')->light('#ffa0c4'))
            ->toArray();

        $this->assertSame('#ff6aa4', $theme['dark']['primary']);
        $this->assertSame('#ffa0c4', $theme['dark']['primaryLight']);
        $this->assertArrayNotHasKey('primaryDark', $theme['dark']);
        // The nested theme must not carry a `dark` of its own.
        $this->assertArrayNotHasKey('dark', $theme['dark']);
    }

    #[Test]
    public function a_platform_emits_only_what_it_was_given(): void
    {
        $platform = DynamicPlatform::make('Acme Clinic')->toArray();

        $this->assertSame('Acme Clinic', $platform['name']);
        $this->assertArrayNotHasKey('icon', $platform);
        $this->assertArrayNotHasKey('favicon', $platform);
        $this->assertArrayNotHasKey('theme', $platform);
    }

    #[Test]
    public function a_full_platform_round_trips(): void
    {
        $platform = DynamicPlatform::make('Acme Clinic')
            ->icon('/storage/brand/logo.png')
            ->favicon('/storage/brand/favicon.png')
            ->theme(DynamicTheme::make('#f04888')->light('#f472a6')->deep('#be2864'))
            ->toArray();

        $this->assertSame([
            'name'    => 'Acme Clinic',
            'icon'    => '/storage/brand/logo.png',
            'favicon' => '/storage/brand/favicon.png',
            'theme'   => [
                'primary'      => '#f04888',
                'primaryLight' => '#f472a6',
                'primaryDark'  => '#be2864',
            ],
        ], $platform);
    }

    #[Test]
    public function an_empty_platform_serialises_to_an_empty_object(): void
    {
        // "Send nothing" is a valid answer — the frontend falls back on every count.
        $this->assertSame([], DynamicPlatform::make()->toArray());
    }
}
