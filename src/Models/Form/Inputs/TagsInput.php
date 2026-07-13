<?php

namespace AriyaTech\DynamicUI\Models\Form\Inputs;

use AriyaTech\DynamicUI\enums\DynamicInputTypes;

/**
 * Free-text chips. The user types, presses Enter/comma, and the value builds up as
 * an ARRAY OF STRINGS — so it submits `tags[0]`, `tags[1]`, … and casts straight
 * onto a JSON column.
 *
 *   TagsInput::make('tags', 'Tags')->value($post->tags)
 *   TagsInput::make('tags', 'Tags')->suggestions(['php', 'vue'])->maxTags(5)
 *
 * Unlike a multi-select this has NO fixed option set — the point is that the user
 * invents the values. Reach for SelectInput::multiple() when the options are known.
 *
 * Show it back with ShowField::tags().
 */
class TagsInput extends DynamicInput {

    /** Optional autocomplete hints. Purely a convenience — NOT a constraint. */
    public array $suggestions = [];

    /** Cap on the number of chips. Null ⇒ unlimited. */
    public ?int $maxTags = null;

    /** Max characters per chip. */
    public int $maxLength = 50;

    public static function make(string $name, string $label): static
    {
        return parent::make($name, $label)->type(DynamicInputTypes::Tags);
    }

    /** @param string[] $suggestions */
    public function suggestions(array $suggestions): static
    {
        $this->suggestions = array_values($suggestions);

        return $this;
    }

    public function maxTags(?int $maxTags): static
    {
        $this->maxTags = $maxTags;

        return $this;
    }

    public function maxLength(int $maxLength): static
    {
        $this->maxLength = $maxLength;

        return $this;
    }

    public function toArray(): array
    {
        return array_merge(parent::toArray(), [
            'suggestions' => $this->suggestions,
            'maxTags'     => $this->maxTags,
            'maxLength'   => $this->maxLength,
        ]);
    }

    /**
     * The field is an array, so the parent's one-key-one-rule assumption doesn't
     * hold and the element rules are emitted separately.
     *
     * `maxLength` is enforced per chip on purpose. The widget caps what a user can
     * TYPE, but the value is an array in the request body — with no per-element rule
     * a client can post a 10MB string and it lands straight in the column.
     */
    public function validationRules(): array
    {
        $key = $this->ruleKey();

        return [
            $key => array_filter([
                $this->required ? 'required' : 'nullable',
                'array',
                $this->maxTags ? "max:{$this->maxTags}" : null,
            ]),
            "{$key}.*" => ['string', "max:{$this->maxLength}"],
        ];
    }
}
