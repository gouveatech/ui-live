<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Demo;

use GouveaTech\Security\Csrf\CsrfTokenStoreInterface;

/** The demo's per-visitor storage (theme, role, last contact) plus its CSRF token store and state binding. */
interface DemoSession
{
    public function get(string $key, string $default): string;

    public function set(string $key, string $value): void;

    /** Secret, per-visitor value the signed live state is bound to; never rendered. */
    public function binding(): string;

    public function csrfStore(): CsrfTokenStoreInterface;
}
