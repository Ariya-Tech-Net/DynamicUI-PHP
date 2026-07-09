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
    case Map = 'map';
    case Hidden = 'hidden';
}
