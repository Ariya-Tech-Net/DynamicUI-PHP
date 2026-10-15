<?php

namespace AriyaTech\DynamicUI\Tests\Serialization;

use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * `LucideIcons::EAGER` documents the icons the frontend bundles (the rest load lazily).
 * Every entry must be a real case — a typo would advertise as instant an icon that
 * the frontend does not have under that name.
 */
class EagerIconsTest extends TestCase
{
    #[Test]
    public function every_eager_name_is_an_icon_case(): void
    {
        foreach (LucideIcons::EAGER as $name)
        {
            $this->assertNotNull(LucideIcons::tryFrom($name), "{$name} is not a LucideIcons case");
        }

        $this->assertCount(50, array_unique(LucideIcons::EAGER));
    }

    #[Test]
    public function is_eager_tells_bundled_from_lazy(): void
    {
        $this->assertTrue(LucideIcons::Store->isEager());
        $this->assertTrue(LucideIcons::Trash2->isEager());
        $this->assertFalse(LucideIcons::Stethoscope->isEager());
    }
}
