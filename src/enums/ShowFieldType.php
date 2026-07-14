<?php

namespace AriyaTech\DynamicUI\enums;

/**
 * How a value is rendered on a dynamic **show** (detail) page — distinct from
 * form input types, since these are display-only (money, link, image, tags…).
 */
enum ShowFieldType: string {
    case Text     = 'text';
    case Number   = 'number';
    case Money    = 'money';
    case Boolean  = 'boolean';
    case Date     = 'date';
    case DateTime = 'datetime';
    case Badge    = 'badge';
    case Link     = 'link';
    case Image    = 'image';
    case Email    = 'email';
    case Phone    = 'phone';
    case Color    = 'color';
    case Tags     = 'tags';
    case Rating   = 'rating';   // filled stars out of `max`; value is a number
    case Actions  = 'actions';  // TableSection cell: value is a ColumnAction[], rendered as buttons
    case Html     = 'html';
    case Map      = 'map';      // read-only map pin; value is { lat, lng }
}
