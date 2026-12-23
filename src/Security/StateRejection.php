<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Security;

use GouveaTech\UiLive\Http\LiveFailure;

/** Why a signed state token was not accepted. Checks run in this order; the first failing one is reported. */
enum StateRejection: string
{
    case Oversized = 'oversized';
    case Malformed = 'malformed';
    case Version = 'version';
    case UnknownKey = 'unknown_key';
    case Signature = 'signature';
    case Expired = 'expired';
    case Component = 'component';
    case Application = 'application';
    case Tenant = 'tenant';
    case Schema = 'schema';

    public function failure(): LiveFailure
    {
        return match ($this) {
            self::Expired => LiveFailure::StateExpired,
            self::Component, self::Application, self::Tenant => LiveFailure::ContextMismatch,
            default => LiveFailure::StateInvalid,
        };
    }
}
