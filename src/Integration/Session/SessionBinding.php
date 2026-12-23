<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Integration\Session;

use GouveaTech\Session\SessionManager;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;

/**
 * A LiveContext binding to the current gouveatech/session session: state signed for one session is refused
 * in any other, including after regenerate() (e.g. at login), which invalidates state rendered before it.
 * The identifier only enters the HMAC; it is never rendered.
 */
final class SessionBinding
{
    private function __construct()
    {
    }

    public static function of(SessionManager $session): string
    {
        if (!$session->isStarted()) {
            $session->start();
        }
        $id = $session->id();
        if ($id === '') {
            throw new InvalidDefinitionException('The session has no identifier to bind live state to.');
        }

        return 'session:' . $id;
    }
}
