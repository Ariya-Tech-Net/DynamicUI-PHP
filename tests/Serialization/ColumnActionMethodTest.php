<?php

namespace AriyaTech\DynamicUI\Tests\Serialization;

use AriyaTech\DynamicUI\enums\FormMethods;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Table\ColumnAction;
use AriyaTech\DynamicUI\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/** A row action that calls its link (§3.3.4) instead of navigating to it. */
class ColumnActionMethodTest extends TestCase
{
    #[Test]
    public function a_plain_link_sends_no_method(): void
    {
        $this->assertArrayNotHasKey('method', ColumnAction::linkAction('/x', LucideIcons::Eye));
    }

    #[Test]
    public function a_post_action_carries_its_method(): void
    {
        $this->assertSame('"POST"', json_encode(ColumnAction::linkAction('/x/retry', LucideIcons::RotateCw, method: FormMethods::Post)['method']));
    }

    #[Test]
    public function get_is_the_same_as_no_method(): void
    {
        $this->assertArrayNotHasKey('method', (new ColumnAction('/x'))->method(FormMethods::Get)->toArray());
    }
}
