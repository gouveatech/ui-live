<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Frame;

use Psr\Http\Message\ServerRequestInterface;

/** Reads the frame a runtime request targets (header "X-GT-Frame"). Invalid ids count as no frame. */
final class FrameRequest
{
    public const HEADER = 'X-GT-Frame';

    private function __construct()
    {
    }

    public static function frame(ServerRequestInterface $request): ?string
    {
        $id = $request->getHeaderLine(self::HEADER);

        return Frames::isValidId($id) ? $id : null;
    }

    public static function targets(ServerRequestInterface $request, string $frame): bool
    {
        return self::frame($request) === $frame;
    }
}
