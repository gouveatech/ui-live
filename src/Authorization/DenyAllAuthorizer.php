<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Authorization;

use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\State\Values;

/** Default authorizer: refuses every protected action until the application configures a real one. */
final class DenyAllAuthorizer implements LiveAuthorizerInterface
{
    public function allows(LiveContext $context, string $ability, string $component, Values $state): bool
    {
        return false;
    }
}
