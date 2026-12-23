<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\State;

/** The only value types live state and action arguments may hold. Objects are never among them. */
enum PropertyType: string
{
    case Boolean = 'bool';
    case Integer = 'int';
    case Float = 'float';
    case String = 'string';
    case Enum = 'enum';
    case ListOf = 'list';
    case Shape = 'shape';
}
