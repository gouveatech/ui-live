<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Authorization;

use Closure;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\State\Values;

/** Authorizer backed by a closure; only a strict boolean true allows. */
final class CallbackAuthorizer implements LiveAuthorizerInterface
{
    /** @param Closure(LiveContext, string, string, Values): bool $decide */
    public function __construct(private readonly Closure $decide)
    {
    }

    public function allows(LiveContext $context, string $ability, string $component, Values $state): bool
    {
        return ($this->decide)($context, $ability, $component, $state) === true;
    }
}
