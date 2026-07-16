<?php

namespace AriyaTech\DynamicUI\enums;
enum DynamicInputTypes: string {
    case String = 'string';
    case Email = 'email';
    /** Masked text input. */
    case Password = 'password';
    /** URL input; validates as `url`. */
    case Url = 'url';
    case File = 'file';
    /** Image upload (a `file` the frontend previews). */
    case Image = 'image';
    case TextAria = 'textAria';
    case TextEditor = 'textEditor';
    case Number = 'number';
    case Color = 'color';
    /**
     * Legacy alias of {@see self::String} — the frontend renders both as a text input.
     * `DynamicInput::text()` emits `String`; this case is kept only so existing
     * payloads and any `->type(Text)` call keep working.
     */
    case Text = 'text';
    case Boolean = 'boolean';
    /** A dropdown. `multiple` is a FLAG on the field, not a separate type. */
    case Select = 'select';
    case Date = 'date';
    case DateTime = 'datetime-local';
    case Time = 'time';
    /** Emoji picker; submits a single emoji — see Form\Inputs\EmojiInput. */
    case Emoji = 'emoji';
    case Badge = 'badge';
    /** Table/card/tree CELL only: a flippable switch over a boolean. */
    case Toggle = 'toggle';
    case Map = 'map';
    /** Drag-sortable list; submits [{id, index}] — see Form\Inputs\OrderableListInput. */
    case OrderableList = 'orderable_list';
    /** Star rating; submits a number — see Form\Inputs\RatingInput. */
    case Rating = 'rating';
    /** Free-text chips; submits an array of strings — see Form\Inputs\TagsInput. */
    case Tags = 'tags';
    /**
     * A list of single values (`features[]`); submits an array of scalars — see
     * Form\Inputs\ListInput. Named ListField, not List: `List` alone reads as the
     * language construct at a glance, and this is the one that shows up in stack traces.
     */
    case ListField = 'list';
    /** Slider; submits a number — see Form\Inputs\RangeInput. */
    case Range = 'range';
    /** Signature pad; submits a base64 PNG data URL — see Form\Inputs\SignatureInput. */
    case Signature = 'signature';
    /** International phone input; submits E.164 — see Form\Inputs\PhoneInput. */
    case Phone = 'phone';
    /** Host-rendered component via the frontend #custom slot — see Form\Inputs\CustomComponentInput. */
    case Custom = 'custom';
    case Hidden = 'hidden';
}
