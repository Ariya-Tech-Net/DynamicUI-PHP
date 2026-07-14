<?php

namespace AriyaTech\DynamicUI\enums;
enum DynamicInputTypes: string {
    case String = 'string';
    case Email = 'email';
    case File = 'file';
    case TextAria = 'textAria';
    case TextEditor = 'textEditor';
    case Number = 'number';
    case Color = 'color';
    case Text = 'text';
    case Boolean = 'boolean';
    case Select = 'select';
    case Date = 'date';
    case DateTime = 'datetime-local';
    case Time = 'time';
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
    /** Slider; submits a number — see Form\Inputs\RangeInput. */
    case Range = 'range';
    /** Signature pad; submits a base64 PNG data URL — see Form\Inputs\SignatureInput. */
    case Signature = 'signature';
    /** International phone input; submits E.164 — see Form\Inputs\PhoneInput. */
    case Phone = 'phone';
    case Hidden = 'hidden';
}
