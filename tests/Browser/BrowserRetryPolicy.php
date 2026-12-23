<?php

declare(strict_types=1);

// Harness copied from gouveatech/ui (MIT, same copyright holder), tests/Browser at e572087; only the namespace changed.

namespace GouveaTech\UiLive\Tests\Browser;

/** Only the previously observed host socket exhaustion is safe to retry automatically. */
final class BrowserRetryPolicy
{
    public static function isKnownHostSocketExhaustion(string $message): bool
    {
        return preg_match('/\bnet::ERR_NO_BUFFER_SPACE\b/', $message) === 1;
    }
}
