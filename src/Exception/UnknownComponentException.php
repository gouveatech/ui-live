<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Exception;

use OutOfBoundsException;

/** No live component is registered under the requested name. */
final class UnknownComponentException extends OutOfBoundsException implements UiLiveException
{
}
