<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Authorization;

use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\State\Values;

/**
 * Decides, on every call, whether an action that declared requires($ability) may run. The signed state proves
 * where the request comes from, never what the user may do: authorization is always checked here.
 */
interface LiveAuthorizerInterface
{
    public function allows(LiveContext $context, string $ability, string $component, Values $state): bool;
}
