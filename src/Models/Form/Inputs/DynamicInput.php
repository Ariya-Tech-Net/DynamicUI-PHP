<?php

namespace AriyaTech\DynamicUI\Models\Form\Inputs;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\DynamicInputTypes;
use AriyaTech\DynamicUI\Models\Table\AllowedValuesSelectInput;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A single dynamic form field.
 *
 * This is the base building block for every field the frontend renders. Select
 * style fields (with options / multiple selection) are represented by the
 * {@see SelectInput} subclass, so this class stays free of select specific
 * concerns and can be reused for any CRM style dynamic form.
 *
 * Build it with the named constructor or, more fluently, the type factories:
 *
 *   DynamicInput::text('first_name', 'First name')->value($user?->first_name)
 *   DynamicInput::number('price', 'Price')->optional()
 *   DynamicInput::boolean('is_active', 'Active')
 */
class DynamicInput implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /** One line of guidance shown under the field ("Shown on the receipt"). */
    public ?string $helper = null;

    /**
     * Text fixed inside the box before / after what the user types — a currency
     * ("IQD"), a unit ("kg", "%"), a scheme ("https://"). Display only: the value
     * submits without it.
     */
    public ?string $prefix = null;
    public ?string $suffix = null;

    /**
     * Voice dictation on a text / textarea field: `true`, or the language codes to
     * offer (`['ar', 'ku']`). Null → no microphone. See {@see voice()}.
     *
     * @var bool|string[]|null
     */
    public bool|array|null $voice = null;

    /** Whether `colSpan()` was called — see {@see effectiveColSpan()}. */
    private bool $colSpanSet = false;

    public function __construct(
        public string            $name,
        public string            $label,
        public ?string           $id = null,
        public DynamicInputTypes $type = DynamicInputTypes::String,
        public mixed             $value = null,
        public ?string           $placeholder = null,
        public ?bool             $required = true,
        public ?int              $colSpan = 1,
        public bool              $disabled = false,
    ) {
        $this->id = $id ?? $name;
    }

    /** Dev-mode summary: just the name, current value, and input type. */
    public function toDevArray(): array
    {
        return ['name' => $this->name, 'value' => $this->value, 'type' => $this->type->value];
    }

    /**
     * Serialize the field into the array shape consumed by the frontend.
     *
     * Falsy values are stripped so the payload only carries meaningful keys
     * (e.g. a non required field omits `required` instead of sending `false`).
     */
    public function toArray(): array
    {
        $data = [
            'id'          => $this->id,
            'name'        => $this->name,
            'label'       => $this->label,
            'type'        => $this->type,
            'value'       => $this->value,
            'placeholder' => $this->placeholder ?? $this->label,
            'colSpan'     => $this->effectiveColSpan(),
        ];

        // A non-required field omits `required` rather than sending `false` — the
        // frontend only ever tests it for truthiness, so absence is the same answer.
        if ($this->required)
        {
            $data['required'] = true;
        }

        // Only advertise `disabled` when set, so most fields stay free of the key.
        if ($this->disabled)
        {
            $data['disabled'] = true;
        }

        // Presentation extras, each OMITTED when unset like every other optional key.
        foreach (['helper', 'prefix', 'suffix'] as $key)
        {
            if ($this->{$key} !== null && $this->{$key} !== '')
            {
                $data[$key] = $this->{$key};
            }
        }

        // `true`, or `{languages: […]}` when restricted. Omitted when off, like
        // every other optional key.
        if ($this->voice)
        {
            $data['voice'] = is_array($this->voice) ? ['languages' => array_values($this->voice)] : true;
        }

        return $data;
    }

    /**
     * Add a microphone that dictates into this field (text / textarea).
     *
     * The frontend uses the browser's recogniser where it can and the
     * `dynamic-ui.voice` server endpoint for the rest (Kurdish) — so set
     * `NUXT_PUBLIC_DYNAMIC_UI_VOICE_TRANSCRIBE_URL` for those languages to appear.
     *
     *   DynamicInput::textarea('notes', 'Notes')->voice()
     *   DynamicInput::text('address', 'Address')->voice(['ar', 'ku'])
     *
     * @param bool|string[] $languages true for every configured language, or a list of codes
     */
    public function voice(bool|array $languages = true): static
    {
        $this->voice = $languages === [] ? null : $languages;

        return $this;
    }

    // ---------------------------------------------------------------------
    // Factory helpers — one per input type.
    // ---------------------------------------------------------------------

    public static function make(string $name, string $label): static
    {
        return new static(name: $name, label: $label);
    }

    public static function text(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::String);
    }

    public static function textarea(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::TextAria);
    }

    /**
     * A rich-text / WYSIWYG editor. The frontend renders a text editor (e.g.
     * TipTap/Quill) for `type: "textEditor"`; the submitted value is an HTML
     * string, so it validates as a string and is best shown back with the
     * {@see \AriyaTech\DynamicUI\Models\Show\ShowField} `html` render type.
     */
    public static function textEditor(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::TextEditor);
    }

    public static function email(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::Email);
    }

    public static function number(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::Number);
    }

    public static function date(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::Date);
    }
    public static function dateTime(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::DateTime);
    }

    /** A clock-only field (HH:MM, no date) — renders an `<input type="time">`. */
    public static function time(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::Time);
    }

    public static function boolean(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::Boolean);
    }

    /** A hex colour picker, clearable by default. @see ColorInput */
    public static function color(string $name, string $label): ColorInput
    {
        return ColorInput::make($name, $label);
    }

    /**
     * An upload of ANY file type — the frontend shows a name/size row with a link
     * to the stored file (existing value = its URL). Use {@see image()} for
     * pictures: that widget previews a thumbnail but also **rejects non-images**,
     * so a contract or spreadsheet sent as `image` can't be picked at all.
     */
    public static function file(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::File);
    }

    /**
     * An image upload — the frontend previews a thumbnail with a full-screen
     * viewer and accepts images only (existing value = its URL). For anything
     * else, use {@see file()}.
     */
    public static function image(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::Image);
    }

    /** A masked text field. Validates `min:8` by default — override with `rules()`. */
    public static function password(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::Password);
    }

    public static function url(string $name, string $label): static
    {
        return static::make($name, $label)->type(DynamicInputTypes::Url);
    }

    /**
     * A hidden field — submitted with its value but never rendered (no label, no
     * widget). Use it to carry identifiers a row needs on submit (e.g. an
     * existing media/record id) instead of a visible, disabled input. Optional by
     * default, since a "new" row legitimately has no value yet.
     */
    public static function hidden(string $name, ?string $label = null): static
    {
        return static::make($name, $label ?? $name)->type(DynamicInputTypes::Hidden)->required(false);
    }

    // ---------------------------------------------------------------------
    // The specialised inputs. They live in their own classes (each carries extra
    // schema and its own validation rules), but they are reachable from here too so
    // `DynamicInput::` is one complete entry point to every form type — you do not
    // have to know which class backs which type before you can build a form.
    // ---------------------------------------------------------------------

    /** A dropdown. @see SelectInput */
    public static function select(string $name, string $label, ?AllowedValuesSelectInput $options = null): SelectInput
    {
        $input = SelectInput::make($name, $label);

        return $options ? $input->options($options) : $input;
    }

    /** A multi-select dropdown. @see SelectInput */
    public static function multiSelect(string $name, string $label, ?AllowedValuesSelectInput $options = null): SelectInput
    {
        return static::select($name, $label, $options)->multiple();
    }

    /** One map widget writing two scalar keys. @see MapInput */
    public static function map(string $name, string $label, string $latField = 'lat', string $lngField = 'lng'): MapInput
    {
        return MapInput::make($name, $label)->latLngFields($latField, $lngField);
    }

    /** A single emoji. @see EmojiInput */
    public static function emoji(string $name, string $label): EmojiInput
    {
        return EmojiInput::make($name, $label);
    }

    /** Star rating; submits a number. @see RatingInput */
    public static function rating(string $name, string $label, int $max = 5): RatingInput
    {
        return RatingInput::make($name, $label)->max($max);
    }

    /** Free-text chips; submits string[]. @see TagsInput */
    public static function tags(string $name, string $label): TagsInput
    {
        return TagsInput::make($name, $label);
    }

    /**
     * A list of single values (`features[]`); submits an array of scalars. @see ListInput
     *
     * `list` is a PHP language construct, but PHP 7+ allows reserved words as method
     * names, so this reads exactly as it should at the call site.
     */
    public static function list(string $name, string $label): ListInput
    {
        return ListInput::make($name, $label);
    }

    /** A slider; submits a number. @see RangeInput */
    public static function range(string $name, string $label, float $min = 0, float $max = 100): RangeInput
    {
        return RangeInput::make($name, $label)->bounds($min, $max);
    }

    /** A signature pad; submits a base64 PNG data URL. @see SignatureInput */
    public static function signature(string $name, string $label): SignatureInput
    {
        return SignatureInput::make($name, $label);
    }

    /** An international phone field; submits E.164. @see PhoneInput */
    public static function phone(string $name, string $label): PhoneInput
    {
        return PhoneInput::make($name, $label);
    }

    /** A drag-sortable list; submits [{id, index}]. @see OrderableListInput */
    public static function orderableList(string $name, string $label): OrderableListInput
    {
        return OrderableListInput::make($name, $label);
    }

    /** A host-rendered field (the frontend #custom slot). @see CustomComponentInput */
    public static function customComponent(string $name, string $label, ?string $component = null): CustomComponentInput
    {
        $input = CustomComponentInput::make($name, $label);

        return $component ? $input->component($component) : $input;
    }

    // ---------------------------------------------------------------------
    // Fluent setters.
    // ---------------------------------------------------------------------

    public function type(DynamicInputTypes $type): static
    {
        $this->type = $type;
        return $this;
    }

    public function value(mixed $value): static
    {
        $this->value = $value;
        return $this;
    }

    public function placeholder(?string $placeholder): static
    {
        $this->placeholder = $placeholder;
        return $this;
    }

    public function required(bool $required = true): static
    {
        $this->required = $required;
        return $this;
    }

    public function optional(): static
    {
        $this->required = false;
        return $this;
    }

    /** Render the field read-only / non-editable (still submitted with its value). */
    public function disabled(bool $disabled = true): static
    {
        $this->disabled = $disabled;
        return $this;
    }

    /** A hint under the field. Errors replace it while they are shown. */
    public function helper(?string $helper): static
    {
        $this->helper = $helper;
        return $this;
    }

    /** Fixed text inside the box, before the value: `->prefix('$')`. Not submitted. */
    public function prefix(?string $prefix): static
    {
        $this->prefix = $prefix;
        return $this;
    }

    /** Fixed text inside the box, after the value: `->suffix('IQD')`. Not submitted. */
    public function suffix(?string $suffix): static
    {
        $this->suffix = $suffix;
        return $this;
    }

    public function colSpan(int $colSpan): static
    {
        $this->colSpan = $colSpan;
        $this->colSpanSet = true;
        return $this;
    }

    /**
     * A multi-line field (textarea, rich-text editor) takes the full row unless told
     * otherwise: half the form's width is a cramped place to write a description, and
     * nobody remembered to widen one. An explicit `->colSpan(1)` still wins.
     */
    protected function effectiveColSpan(): ?int
    {
        $multiLine = in_array($this->type, [DynamicInputTypes::TextAria, DynamicInputTypes::TextEditor], true);

        return $multiLine && !$this->colSpanSet && ($this->colSpan ?? 1) < 2 ? 2 : $this->colSpan;
    }

    public function id(string $id): static
    {
        $this->id = $id;
        return $this;
    }

    // ---------------------------------------------------------------------
    // Validation rule derivation (so a form is one source of truth).
    // ---------------------------------------------------------------------

    /**
     * Laravel validation rules this field implies, keyed by its dot-notation
     * name. Merge these with any extra constraints (unique, min, regex, …) in a
     * FormRequest — see app/BaseClasses/README.md.
     *
     * @return array<string, array>
     */
    public function validationRules(): array
    {
        return [$this->ruleKey() => $this->baseRules()];
    }

    /**
     * The raw request field name(s) this input submits — the keys a client (e.g.
     * Postman) puts in the request body. Almost always the single `name`; inputs
     * that write more than one key (a {@see MapInput} → lat + lng) override this.
     *
     * @return string[]
     */
    public function formRequestNames(): array
    {
        return [$this->name];
    }

    protected function baseRules(): array
    {
        return array_merge(
            [$this->required ? 'required' : 'nullable'],
            $this->typeRules(),
        );
    }

    /**
     * The rules a field's TYPE implies.
     *
     * A list, not a single rule: several types need more than one (a colour is a
     * string *and* a hex pattern; a password is a string *and* a minimum length), and
     * the old single-string version silently collapsed them to `string` — so a `color`
     * field accepted "banana" and a `url` field accepted anything at all.
     *
     * The specialised inputs (select, map, rating, tags, range, signature, phone,
     * orderable list) override `validationRules()` wholesale, because their payloads
     * are not one scalar under one key.
     */
    protected function typeRules(): array
    {
        return match ($this->type)
        {
            DynamicInputTypes::Email => ['email'],
            DynamicInputTypes::Url => ['url'],
            DynamicInputTypes::Number => ['numeric'],
            DynamicInputTypes::Date, DynamicInputTypes::DateTime => ['date'],
            DynamicInputTypes::Time => ['date_format:H:i'],
            DynamicInputTypes::Boolean => ['boolean'],
            DynamicInputTypes::File, DynamicInputTypes::Image => ['file'],
            // #rgb or #rrggbb. The picker can only ever emit a valid hex, which is
            // exactly why the rule has to exist: the request body is JSON.
            DynamicInputTypes::Color => ['string', 'regex:/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            DynamicInputTypes::Password => ['string', 'min:8'],
            // One emoji: pictographic codepoints, plus the zero-width joiner, the
            // variation selector and the skin-tone modifiers a single glyph is built
            // from. Bounded, or "one emoji" is a free-text column.
            DynamicInputTypes::Emoji => [
                'string',
                'max:16',
                'regex:/^[\p{Extended_Pictographic}\x{200D}\x{FE0F}\x{1F3FB}-\x{1F3FF}\x{20E3}\x{0023}\x{002A}\x{0030}-\x{0039}]+$/u',
            ],
            default => ['string'],
        };
    }

    /**
     * @deprecated Use {@see typeRules()}. Kept so an override in a consuming app keeps
     *             compiling; it returns the first type rule only.
     */
    protected function typeRule(): string
    {
        return (string) ($this->typeRules()[0] ?? 'string');
    }

    /** Convert a (possibly bracketed) field name to a validation key: foo[bar][0][baz] → foo.bar.*.baz */
    protected function ruleKey(): string
    {
        $name = str_replace('][', '.', $this->name);
        $name = str_replace(['[', ']'], ['.', ''], $name);

        return collect(explode('.', $name))
            ->map(fn(string $segment) => is_numeric($segment) ? '*' : $segment)
            ->implode('.');
    }
}
