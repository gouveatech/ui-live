<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Integration\Multitenant;

use GouveaTech\Multitenant\TenantContext;

/** The LiveContext tenant of a resolved gouveatech/multitenant context: its canonical tenant id. */
final class TenantBinding
{
    private function __construct()
    {
    }

    public static function of(?TenantContext $context): ?string
    {
        return $context?->tenantId()->canonicalValue();
    }
}
