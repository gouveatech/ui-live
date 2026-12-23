<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Http;

use GouveaTech\UiLive\Component\LiveComponentInterface;
use GouveaTech\UiLive\State\Values;

/** A processed live submission: the component, its instance id and its new (validated) state. */
final class LiveResult
{
    public function __construct(
        public readonly LiveComponentInterface $component,
        public readonly string $id,
        public readonly Values $state,
        public readonly string $action,
    ) {
    }
}
