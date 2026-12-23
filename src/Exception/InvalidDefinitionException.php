<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Exception;

use LogicException;

/** A component, action, property, frame or configuration was declared incorrectly by application code. */
final class InvalidDefinitionException extends LogicException implements UiLiveException
{
}
