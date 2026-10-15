<?php

namespace AriyaTech\DynamicUI\Tests\Serialization;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;
use AriyaTech\DynamicUI\Models\Form\Inputs\DynamicInput;
use AriyaTech\DynamicUI\Models\Form\Inputs\SelectInput;
use AriyaTech\DynamicUI\Models\Form\SelectInputValue;
use AriyaTech\DynamicUI\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * `helper`, `prefix` and `suffix` — presentation-only keys on any field
 * (NUXT_INTEGRATION.md §2.1). Like every optional key they are OMITTED when unset,
 * and the subclasses that build their own payload on top of the base keep them.
 */
class InputPresentationTest extends TestCase
{
    #[Test]
    public function unset_presentation_keys_are_omitted(): void
    {
        $data = DynamicInput::number('price', 'Price')->toArray();

        $this->assertArrayNotHasKey('helper', $data);
        $this->assertArrayNotHasKey('prefix', $data);
        $this->assertArrayNotHasKey('suffix', $data);
    }

    #[Test]
    public function set_presentation_keys_are_emitted(): void
    {
        $data = DynamicInput::number('price', 'Price')
            ->helper('Before discounts')
            ->prefix('$')
            ->suffix('IQD')
            ->toArray();

        $this->assertSame('Before discounts', $data['helper']);
        $this->assertSame('$', $data['prefix']);
        $this->assertSame('IQD', $data['suffix']);
    }

    #[Test]
    public function an_empty_string_counts_as_unset(): void
    {
        $data = DynamicInput::text('site', 'Site')->prefix('')->suffix(null)->toArray();

        $this->assertArrayNotHasKey('prefix', $data);
        $this->assertArrayNotHasKey('suffix', $data);
    }

    #[Test]
    public function a_subclass_keeps_the_helper(): void
    {
        $data = SelectInput::make('status', 'Status')->helper('Who can see it')->toArray();

        $this->assertSame('Who can see it', $data['helper']);
    }

    #[Test]
    public function a_select_display_is_emitted_only_when_not_the_dropdown(): void
    {
        $this->assertArrayNotHasKey('display', SelectInput::make('plan', 'Plan')->toArray());
        $this->assertArrayNotHasKey('display', SelectInput::make('plan', 'Plan')->display('dropdown')->toArray());
        $this->assertSame('cards', SelectInput::make('plan', 'Plan')->cards()->toArray()['display']);
        $this->assertSame('ui-theme', SelectInput::make('look', 'Look')->display(' UI-Theme ')->toArray()['display']);
    }

    #[Test]
    public function an_unknown_display_falls_back_to_the_dropdown(): void
    {
        $this->assertArrayNotHasKey('display', SelectInput::make('plan', 'Plan')->display('carousel')->toArray());
    }

    #[Test]
    public function an_option_description_is_emitted_when_set(): void
    {
        $with = (new SelectInputValue('pro', 'Pro', description: 'For teams'))->toArray();
        $without = (new SelectInputValue('free', 'Free'))->toArray();

        $this->assertSame('For teams', $with['description']);
        $this->assertArrayNotHasKey('description', $without);
    }

    #[Test]
    public function multi_line_fields_take_the_full_row_by_default(): void
    {
        $this->assertSame(2, DynamicInput::textarea('notes', 'Notes')->toArray()['colSpan']);
        $this->assertSame(2, DynamicInput::textEditor('body', 'Body')->toArray()['colSpan']);
        $this->assertSame(2, DynamicInput::text('x', 'X')->type(DynamicInputTypes::TextAria)->toArray()['colSpan']);
        $this->assertSame(1, DynamicInput::text('name', 'Name')->toArray()['colSpan']);
    }

    #[Test]
    public function an_explicit_col_span_beats_the_multi_line_default(): void
    {
        $this->assertSame(1, DynamicInput::textarea('notes', 'Notes')->colSpan(1)->toArray()['colSpan']);
        $this->assertSame(1, DynamicInput::make('notes', 'Notes')->colSpan(1)->type(DynamicInputTypes::TextEditor)->toArray()['colSpan']);
    }
}
