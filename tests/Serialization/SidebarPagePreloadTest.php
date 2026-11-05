<?php

namespace AriyaTech\DynamicUI\Tests\Serialization;

use AriyaTech\DynamicUI\Contracts\PageResolver;
use AriyaTech\DynamicUI\Models\Page\DynamicPage;
use AriyaTech\DynamicUI\Models\Sidebar\DynamicSidebar;
use AriyaTech\DynamicUI\Models\Sidebar\SidebarItem;
use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Http\Request;
use RuntimeException;

/** §9.6: which sidebar links carry their page descriptor, and which must not. */
class SidebarPagePreloadTest extends TestCase
{
    /** @var string[] every path a handler actually ran for */
    private array $resolved = [];

    private function resolver(): PageResolver
    {
        return new class($this->resolved) implements PageResolver {
            public function __construct(private array &$resolved)
            {
            }

            public function resolve(string $path, Request $request): ?DynamicPage
            {
                $this->resolved[] = $path;

                return match ($path)
                {
                    '/products'  => DynamicPage::tableFrom('/api/products/schema', '/api/products/rows')->title('Products'),
                    '/settings'  => DynamicPage::html('<p>inline, so it can hold live values</p>'),
                    '/broken'    => throw new RuntimeException('this screen is broken'),
                    default      => null,
                };
            }
        };
    }

    private function sidebar(): DynamicSidebar
    {
        return DynamicSidebar::make('App')->withoutPlatformSettings()
            ->item(SidebarItem::make('/', 'Dashboard'))
            ->item(SidebarItem::make('/settings', 'Settings'))
            ->item(SidebarItem::make('/broken', 'Broken'))
            ->item(SidebarItem::make('/missing', 'Missing'))
            ->item(SidebarItem::make('', 'Catalog')->children(
                SidebarItem::make('https://panel.example/products/', 'Products'),
            ));
    }

    public function test_nothing_is_preloaded_unless_asked(): void
    {
        $nav = $this->sidebar()->toArray()['nav'];

        $this->assertArrayNotHasKey('page', $nav[1]);
        $this->assertArrayNotHasKey('page', $nav[4]['children'][0]);
    }

    public function test_a_pointer_descriptor_rides_on_its_link_at_any_depth(): void
    {
        $nav = $this->sidebar()->preloadPages($this->resolver(), new Request())->toArray()['nav'];

        $page = $nav[4]['children'][0]['page'];
        $this->assertSame('table', $page['type']);
        $this->assertSame('/api/products/schema', $page['schemaUrl']);
        $this->assertSame('/api/products/rows', $page['dataUrl']);
        $this->assertSame('Products', $page['title']);
    }

    public function test_an_inline_page_is_not_preloaded_because_its_values_would_freeze(): void
    {
        $nav = $this->sidebar()->preloadPages($this->resolver(), new Request())->toArray()['nav'];

        $this->assertArrayNotHasKey('page', $nav[1]);
    }

    public function test_an_excepted_page_never_runs_its_handler(): void
    {
        $this->sidebar()->preloadPages($this->resolver(), new Request(), except: ['/', 'settings/']);

        $this->assertNotContains('/', $this->resolved);
        $this->assertNotContains('/settings', $this->resolved);
        $this->assertContains('/products', $this->resolved);
    }

    public function test_a_failing_or_missing_page_only_loses_its_own_preload(): void
    {
        $nav = $this->sidebar()->preloadPages($this->resolver(), new Request())->toArray()['nav'];

        $this->assertArrayNotHasKey('page', $nav[2]);
        $this->assertArrayNotHasKey('page', $nav[3]);
        $this->assertArrayHasKey('page', $nav[4]['children'][0]);
    }

    public function test_a_group_parent_is_not_resolved(): void
    {
        $this->sidebar()->preloadPages($this->resolver(), new Request());

        $this->assertSame(1, count(array_keys($this->resolved, '/products')));
        $this->assertSame(['/', '/settings', '/broken', '/missing', '/products'], $this->resolved);
    }
}
