<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Security;

use GouveaTech\UiLive\Exception\UiLiveException;
use RuntimeException;

/** A signed state token was refused before any of its content was trusted. */
final class StateRejectedException extends RuntimeException implements UiLiveException
{
    public function __construct(public readonly StateRejection $reason)
    {
        parent::__construct('Signed live state rejected: ' . $reason->value . '.');
    }
}
