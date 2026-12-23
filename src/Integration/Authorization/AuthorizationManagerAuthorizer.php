<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Integration\Authorization;

use Closure;
use GouveaTech\Authorization\Authorization\AuthorizationManager;
use GouveaTech\Authorization\Request\AuthorizationRequest;
use GouveaTech\UiLive\Authorization\LiveAuthorizerInterface;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\State\Values;

/**
 * Delegates live action authorization to gouveatech/authorization. The application maps each call to an
 * AuthorizationRequest (principal, permission named by the ability, tenant context, optional resource); a null
 * request (e.g. no authenticated principal) denies.
 */
final class AuthorizationManagerAuthorizer implements LiveAuthorizerInterface
{
    /** @param Closure(LiveContext, string, string, Values): ?AuthorizationRequest $requests */
    public function __construct(private readonly AuthorizationManager $manager, private readonly Closure $requests)
    {
    }

    public function allows(LiveContext $context, string $ability, string $component, Values $state): bool
    {
        $request = ($this->requests)($context, $ability, $component, $state);

        return $request !== null && $this->manager->allows($request);
    }
}
