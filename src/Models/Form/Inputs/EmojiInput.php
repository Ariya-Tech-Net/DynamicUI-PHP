<?php

namespace AriyaTech\DynamicUI\Models\Form\Inputs;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;

/**
 * An emoji picker — a searchable grid of emoji; submits the chosen glyph as a string.
 *
 *   EmojiInput::make('icon', 'Icon')->value($category?->icon);
 *   DynamicInput::emoji('icon', 'Icon');            // the same thing
 *
 * The value is the emoji itself ("🍎"), not a shortcode (":apple:") or a codepoint
 * ("U+1F34E"). It renders anywhere a string renders — a table cell, a tree node, a
 * show field — with no decoding step and no lookup table to keep in sync.
 *
 * Store it in a **utf8mb4** column. MySQL's "utf8" is three bytes per character and
 * cannot hold an emoji at all: the insert either throws or silently truncates the row
 * at the emoji, depending on strict mode.
 */
class EmojiInput extends DynamicInput {

    /** Allow more than one emoji (e.g. a small sequence). */
    public bool $multiple = false;

    public static function make(string $name, string $label): static
    {
        return parent::make($name, $label)->type(DynamicInputTypes::Emoji);
    }

    public function multiple(bool $multiple = true): static
    {
        $this->multiple = $multiple;

        return $this;
    }

    public function toArray(): array
    {
        return array_merge(parent::toArray(), ['multiple' => $this->multiple]);
    }

    /**
     * Validated against the emoji codepoint ranges, not merely as a string.
     *
     * The picker can only ever produce an emoji, which is precisely why the rule is
     * needed: the field submits a plain string in a JSON body, and without a pattern
     * this is an unbounded free-text column wearing an emoji picker as a costume.
     *
     * `max:16` (not 1 or 4) because a single rendered emoji is often several
     * codepoints — a ZWJ sequence like 👨‍👩‍👧‍👦 is seven, and a skin-tone variant two.
     * Counting glyphs is not something a `max:` rule can do.
     */
    public function validationRules(): array
    {
        return [
            $this->ruleKey() => [
                $this->required ? 'required' : 'nullable',
                'string',
                $this->multiple ? 'max:64' : 'max:16',
                'regex:/^[\p{Extended_Pictographic}\x{200D}\x{FE0F}\x{1F3FB}-\x{1F3FF}\x{20E3}\x{0023}\x{002A}\x{0030}-\x{0039}]+$/u',
            ],
        ];
    }
}
