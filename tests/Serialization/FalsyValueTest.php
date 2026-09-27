<?php

namespace AriyaTech\DynamicUI\Tests\Serialization;

use AriyaTech\DynamicUI\Models\Form\Inputs\DynamicInput;
use AriyaTech\DynamicUI\Models\Form\Inputs\SelectInput;
use AriyaTech\DynamicUI\Models\Form\SelectInputValue;
use AriyaTech\DynamicUI\Models\Table\AllowedValuesSelectInput;
use AriyaTech\DynamicUI\Models\Table\TableColumn;
use AriyaTech\DynamicUI\Models\Show\ShowField;
use AriyaTech\DynamicUI\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * The falsy-value contract: **absent means "not set", never "set to something falsy".**
 *
 * `array_filter($array)` with no callback drops every falsy value — `0`, `'0'`, `''`,
 * `false`, `[]` — not just `null`. Nine of this package's `array_filter()` calls were
 * written that way; six build validation-rule lists, where dropping an empty rule is the
 * point, and three were serialising payloads, where it silently deleted real data.
 *
 * The damage is invisible from PHP: the builder looks right, the JSON is well-formed,
 * and the value is simply gone. A status dropdown whose "Inactive" option is `0`
 * shipped that option with no value at all.
 */
class FalsyValueTest extends TestCase
{
    // -----------------------------------------------------------------------
    // SelectInputValue — one <option>
    // -----------------------------------------------------------------------

    #[Test]
    public function an_option_keeps_a_zero_value(): void
    {
        $option = (new SelectInputValue('0', 'Inactive'))->toArray();

        $this->assertArrayHasKey('value', $option, '"0" is a real option value, not an absent one');
        $this->assertSame('0', $option['value']);
        $this->assertSame('Inactive', $option['text']);
    }

    #[Test]
    public function an_option_keeps_a_zero_label(): void
    {
        // A quantity, a floor number, a rating — "0" is an ordinary thing to show.
        $option = (new SelectInputValue('7', '0'))->toArray();

        $this->assertArrayHasKey('text', $option);
        $this->assertSame('0', $option['text']);
    }

    #[Test]
    public function an_option_omits_empty_translations(): void
    {
        // Not every falsy value should survive: an empty translations map means "none",
        // and emitting it on every option of every select is payload with no reader.
        $option = (new SelectInputValue('1', 'Active'))->toArray();

        $this->assertArrayNotHasKey('value_translations', $option);
    }

    #[Test]
    public function an_option_marks_only_the_selected_one(): void
    {
        $selected = (new SelectInputValue('0', 'Inactive', [], '0'))->toArray();
        $other    = (new SelectInputValue('1', 'Active', [], '0'))->toArray();

        $this->assertTrue($selected['is_selected']);
        $this->assertArrayNotHasKey('is_selected', $other);

        // The selected option must still carry its value — this is the exact pair that
        // made an edit form open with a blank dropdown over a row that had a value.
        $this->assertSame('0', $selected['value']);
    }

    // -----------------------------------------------------------------------
    // SelectInput — the field
    // -----------------------------------------------------------------------

    #[Test]
    public function a_select_keeps_a_zero_current_value(): void
    {
        $field = SelectInput::make('status', 'Status')
            ->options(AllowedValuesSelectInput::static([
                new SelectInputValue('0', 'Inactive'),
                new SelectInputValue('1', 'Active'),
            ]))
            ->value('0')
            ->toArray();

        $this->assertArrayHasKey('value', $field, 'an edit form must reopen on the stored value');
        $this->assertSame('0', $field['value']);
    }

    #[Test]
    public function a_select_does_not_lose_inherited_keys(): void
    {
        // SelectInput wraps the BASE payload, so a falsy-filter there strips whatever the
        // base class chose to always emit — `value`, `required`, `colSpan`, `placeholder`.
        $field = SelectInput::make('status', 'Status')
            ->options(AllowedValuesSelectInput::static([new SelectInputValue('1', 'Active')]))
            ->toArray();

        foreach (['id', 'name', 'label', 'type', 'placeholder', 'required', 'colSpan'] as $key)
        {
            $this->assertArrayHasKey($key, $field, "the base input always emits `$key`");
        }
    }

    #[Test]
    public function a_non_required_field_omits_required(): void
    {
        // NUXT_INTEGRATION.md §2: `required` is OMITTED when false. Until v1.15.1 the
        // docblock promised this while the code still emitted `'required' => false`.
        $optional = DynamicInput::text('nickname', 'Nickname')->optional()->toArray();
        $this->assertArrayNotHasKey('required', $optional);

        $required = DynamicInput::text('name', 'Name')->toArray();
        $this->assertTrue($required['required']);
    }

    // -----------------------------------------------------------------------
    // Classes that already filtered on `!== null` — regression guards
    // -----------------------------------------------------------------------

    #[Test]
    public function a_show_field_keeps_a_zero_value(): void
    {
        $field = ShowField::number('Sort order', 0)->toArray();

        $this->assertArrayHasKey('value', $field);
        $this->assertSame(0, $field['value']);
    }

    #[Test]
    public function a_show_field_keeps_a_false_value(): void
    {
        $field = ShowField::boolean('Published', false)->toArray();

        $this->assertArrayHasKey('value', $field, 'false is the whole point of a boolean field');
        $this->assertFalse($field['value']);
    }

    #[Test]
    public function a_column_keeps_its_false_flags(): void
    {
        $column = TableColumn::text('name')->notSortable()->notSearchable()->toArray();

        $this->assertFalse($column['sortable']);
        $this->assertFalse($column['searchable']);
    }

    #[Test]
    public function a_base_input_keeps_a_zero_value(): void
    {
        $field = DynamicInput::number('quantity', 'Quantity')->value(0)->toArray();

        $this->assertArrayHasKey('value', $field);
        $this->assertSame(0, $field['value']);
    }

    // -----------------------------------------------------------------------
    // AllowedValuesSelectInput
    // -----------------------------------------------------------------------

    #[Test]
    public function a_table_backed_allowed_values_keeps_its_search_url(): void
    {
        $allowed = AllowedValuesSelectInput::table('/admin/customers/search')->toArray();

        $this->assertSame('table', $allowed['type']);
        $this->assertSame('/admin/customers/search', $allowed['search_url']);
    }
}
