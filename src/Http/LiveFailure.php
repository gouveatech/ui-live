<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Http;

/**
 * Stable reason a live request was refused, with its HTTP status. The code is what the client and the logs see:
 * it names the rule that failed, never the value that failed it.
 */
enum LiveFailure: string
{
    case MethodNotAllowed = 'method_not_allowed';
    case UnsupportedMediaType = 'unsupported_media_type';
    case PayloadTooLarge = 'payload_too_large';
    case Malformed = 'malformed';
    case CrossSite = 'cross_site';
    case Csrf = 'csrf';
    case UnknownComponent = 'unknown_component';
    case UnknownAction = 'unknown_action';
    case StateInvalid = 'state_invalid';
    case StateExpired = 'state_expired';
    case ContextMismatch = 'context_mismatch';
    case MassAssignment = 'mass_assignment';
    case InvalidInput = 'invalid_input';
    case Forbidden = 'forbidden';

    public function status(): int
    {
        return match ($this) {
            self::MethodNotAllowed => 405,
            self::UnsupportedMediaType => 415,
            self::PayloadTooLarge => 413,
            self::Malformed, self::UnknownAction, self::StateInvalid, self::MassAssignment => 400,
            self::CrossSite, self::Csrf, self::ContextMismatch, self::Forbidden => 403,
            self::UnknownComponent => 404,
            self::StateExpired => 409,
            self::InvalidInput => 422,
        };
    }
}
