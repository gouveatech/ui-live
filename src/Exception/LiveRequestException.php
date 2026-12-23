<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Exception;

use GouveaTech\UiLive\Http\LiveFailure;
use RuntimeException;

/**
 * A live request was refused. It carries a stable failure code and its HTTP status; the message is generic
 * and safe to log, and nothing taken from the request is echoed in it.
 */
final class LiveRequestException extends RuntimeException implements UiLiveException
{
    public function __construct(public readonly LiveFailure $failure)
    {
        parent::__construct('Live request refused: ' . $failure->value . '.');
    }
}
