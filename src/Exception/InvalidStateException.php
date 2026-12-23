<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Exception;

use InvalidArgumentException;

/** A state or argument value does not match its declared property. The message never echoes the rejected value. */
final class InvalidStateException extends InvalidArgumentException implements UiLiveException
{
    public function __construct(string $message, public readonly string $property = '')
    {
        parent::__construct($message);
    }
}
