<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Http;

/**
 * What a page receives when a live form was posted without JavaScript: either the result to render, or the
 * failure to report (with the HTTP status the page should answer with).
 */
final class LiveOutcome
{
    private function __construct(public readonly ?LiveResult $result, public readonly ?LiveFailure $failure)
    {
    }

    public static function succeeded(LiveResult $result): self
    {
        return new self($result, null);
    }

    public static function failed(LiveFailure $failure): self
    {
        return new self(null, $failure);
    }

    public function status(): int
    {
        return $this->failure?->status() ?? 200;
    }
}
