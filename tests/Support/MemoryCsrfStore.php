<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Support;

use GouveaTech\Security\Csrf\CsrfTokenStoreInterface;

final class MemoryCsrfStore implements CsrfTokenStoreInterface
{
    /** @var array<string, int> */
    private array $tokens = [];

    /** @return array<string, int> */
    public function all(): array
    {
        return $this->tokens;
    }

    public function add(string $token, int $expiresAt, int $now, int $maximum): void
    {
        $this->tokens[$token] = $expiresAt;
    }

    public function clear(): void
    {
        $this->tokens = [];
    }
}
