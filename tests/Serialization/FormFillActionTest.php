<?php

namespace AriyaTech\DynamicUI\Tests\Serialization;

use AriyaTech\DynamicUI\enums\FormMethods;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Models\Form\DynamicForm;
use AriyaTech\DynamicUI\Models\Form\FormFillAction;
use AriyaTech\DynamicUI\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * `fillActions` (NUXT_INTEGRATION.md §2.18): buttons beside the submit that send the
 * current values to an endpoint and fill the form with its answer.
 */
class FormFillActionTest extends TestCase
{
    #[Test]
    public function a_form_without_fill_actions_omits_the_key(): void
    {
        $this->assertArrayNotHasKey('fillActions', DynamicForm::make('/save', '/back')->toArray());
    }

    #[Test]
    public function fill_actions_serialize_in_order_with_post_left_implicit(): void
    {
        $form = DynamicForm::make('/save', '/back')
            ->fillAction(FormFillAction::translate('/translate'))
            ->fillAction('Suggest', '/suggest', LucideIcons::Sparkles)
            ->fillAction(FormFillAction::make('Recalculate', '/calc')->method(FormMethods::Put))
            ->toArray();

        $this->assertSame([
            ['label' => 'Translate', 'url' => '/translate', 'icon' => 'Languages'],
            ['label' => 'Suggest', 'url' => '/suggest', 'icon' => 'Sparkles'],
            ['label' => 'Recalculate', 'url' => '/calc', 'method' => 'PUT'],
        ], $form['fillActions']);
    }

    #[Test]
    public function the_translate_label_follows_the_locale(): void
    {
        app()->setLocale('ar');

        $this->assertSame('ترجمة', FormFillAction::translate('/t')->toArray()['label']);
    }
}
