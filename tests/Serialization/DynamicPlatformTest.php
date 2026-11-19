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
    public function a_ui_theme_is_normalised_and_an_unknown_one_is_dropped(): void
    {
        $this->assertSame('material', DynamicPlatform::make('X')->uiTheme(' Material ')->toArray()['uiTheme']);
        // Unknown ⇒ absent, so the frontend's default look applies (§11.11).
        $this->assertArrayNotHasKey('uiTheme', DynamicPlatform::make('X')->uiTheme('bootstrap')->toArray());
        $this->assertArrayNotHasKey('uiTheme', DynamicPlatform::make('X')->uiTheme(null)->toArray());
    }

    #[Test]
    public function contact_details_are_trimmed_and_a_blank_one_is_absent(): void
    {
        $platform = DynamicPlatform::make('X')->contactEmail(' hi@acme.test ')->contactPhone('+1 555 0100')->toArray();

        $this->assertSame('hi@acme.test', $platform['contactEmail']);
        $this->assertSame('+1 555 0100', $platform['contactPhone']);

        // Blank ⇒ absent (§11.3), so the frontend keeps its own fallback rather than
        // rendering an empty mailto:.
        $blank = DynamicPlatform::make('X')->contactEmail('  ')->contactPhone(null)->toArray();
        $this->assertArrayNotHasKey('contactEmail', $blank);
        $this->assertArrayNotHasKey('contactPhone', $blank);
    }

    #[Test]
    public function address_and_hours_are_trimmed_and_a_blank_one_is_absent(): void
    {
        $platform = DynamicPlatform::make('X')->contactAddress(' 1 Main St ')->contactHours('Mon–Fri, 9–17')->toArray();

        $this->assertSame('1 Main St', $platform['contactAddress']);
        $this->assertSame('Mon–Fri, 9–17', $platform['contactHours']);

        $blank = DynamicPlatform::make('X')->contactAddress('  ')->contactHours(null)->toArray();
        $this->assertArrayNotHasKey('contactAddress', $blank);
        $this->assertArrayNotHasKey('contactHours', $blank);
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

    #[Test]
    public function a_dark_logo_is_absent_until_it_is_set(): void
    {
        // Absent means "use the light one in both modes", so it must not appear as
        // an empty string — the frontend's fallback is keyed on the key missing.
        $platform = DynamicPlatform::make()->icon('/logo.png')->toArray();

        $this->assertSame('/logo.png', $platform['icon']);
        $this->assertArrayNotHasKey('iconDark', $platform);
        $this->assertArrayNotHasKey('faviconDark', $platform);
    }

    #[Test]
    public function dark_variants_round_trip(): void
    {
        $platform = DynamicPlatform::make()
            ->icon('/logo.png')->iconDark('/logo-dark.png')
            ->favicon('/fav.png')->faviconDark('/fav-dark.png')
            ->toArray();

        $this->assertSame('/logo-dark.png', $platform['iconDark']);
        $this->assertSame('/fav-dark.png', $platform['faviconDark']);
    }

    #[Test]
    public function a_preset_carries_both_modes(): void
    {
        // A preset is the package asserting a PAIR that reads in both modes — that
        // is what separates it from a tenant who picked one colour, where the
        // stylesheet chains the light brand into dark mode on its own.
        $theme = DynamicTheme::preset('emerald')->toArray();

        $this->assertSame('#059669', $theme['primary']);
        $this->assertSame('#34d399', $theme['dark']['primary']);
        $this->assertSame('#6ee7b7', $theme['dark']['primaryLight']);
    }

    #[Test]
    public function the_default_panel_preset_exists_under_that_name(): void
    {
        // `panel` is what the frontend paints when a platform response carries no
        // colours at all — renaming it here silently un-brands every such tenant.
        $this->assertContains('panel', DynamicTheme::presetNames());
        $this->assertSame('#4f46e5', DynamicTheme::preset('panel')->primary);
    }

    #[Test]
    public function there_are_ten_named_presets(): void
    {
        $options = DynamicTheme::presetOptions();

        $this->assertCount(10, $options);
        // The SLUG is stored and the LABEL is shown; keeping them separate is
        // what lets a display name change without migrating a settings column.
        $this->assertSame('Light Blue', $options['light-blue']);
        $this->assertSame('Forest Green', $options['emerald']);
        $this->assertSame('Indigo Panel', $options['panel']);
    }

    #[Test]
    public function the_original_eight_slugs_still_resolve(): void
    {
        // v1.10.0 shipped these and a tenant may have one stored. Renaming a
        // slug silently un-brands them, so the labels changed and the keys did not.
        foreach (['panel', 'emerald', 'blue', 'violet', 'rose', 'amber', 'slate', 'teal'] as $slug)
        {
            $this->assertNotNull(DynamicTheme::preset($slug)->primary, "$slug stopped resolving");
        }
    }

    #[Test]
    public function a_preset_sets_all_four_colours_in_both_modes(): void
    {
        $theme = DynamicTheme::preset('light-blue')->toArray();

        $this->assertSame('#0284c7', $theme['primary']);
        $this->assertSame('#38bdf8', $theme['primaryLight']);
        $this->assertSame('#075985', $theme['primaryDark']);
        $this->assertSame('#14b8a6', $theme['secondary']);

        $this->assertSame('#38bdf8', $theme['dark']['primary']);
        $this->assertSame('#2dd4bf', $theme['dark']['secondary']);
    }

    #[Test]
    public function an_unset_secondary_stays_absent(): void
    {
        // Absent, not empty — the stylesheet chains --dui-secondary through to
        // the PRIMARY when it is undefined, so an app that never set an accent
        // looks monochrome-branded rather than sprouting a second hue.
        $theme = DynamicTheme::make('#f04888')->toArray();

        $this->assertArrayNotHasKey('secondary', $theme);
    }

    #[Test]
    public function a_preset_swatch_carries_its_four_light_colours(): void
    {
        $swatch = DynamicTheme::presetSwatch('crimson');

        $this->assertSame('Crimson', $swatch['label']);
        $this->assertSame(['label', 'primary', 'light', 'deep', 'secondary'], array_keys($swatch));
        $this->assertNull(DynamicTheme::presetSwatch('nope'));
    }

    #[Test]
    public function an_unknown_preset_degrades_to_an_empty_theme(): void
    {
        // A preset name normally comes from a settings row; a typo there must not
        // 500 the public branding endpoint.
        $this->assertSame([], DynamicTheme::preset('chartreuse')->toArray());
    }
}
