<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Demo;

use GouveaTech\Security\Csrf\CsrfTokenStoreInterface;

/** In-memory session for in-process tests: values, a fixed binding and an in-memory CSRF token store. */
final class MemoryDemoSession implements DemoSession, CsrfTokenStoreInterface
{
    /** @var array<string, string> */
    private array $values = [];

    /** @var array<string, int> */
    private array $tokens = [];

    public function __construct(private readonly string $binding = 'session:test-visitor')
    {
    }

    public function get(string $key, string $default): string
    {
        return $this->values[$key] ?? $default;
    }

    public function set(string $key, string $value): void
    {
        $this->values[$key] = $value;
    }

    public function binding(): string
    {
        return $this->binding;
    }

    public function csrfStore(): CsrfTokenStoreInterface
    {
        return $this;
    }

    public function all(): array
    {
        return $this->tokens;
    }

    public function add(string $token, int $expiresAt, int $now, int $maximum): void
    {
        foreach ($this->tokens as $existing => $expiry) {
            if ($expiry <= $now) {
                unset($this->tokens[$existing]);
            }
        }
        asort($this->tokens, SORT_NUMERIC);
        while (count($this->tokens) >= $maximum) {
            unset($this->tokens[array_key_first($this->tokens)]);
        }
        $this->tokens[$token] = $expiresAt;
    }

    public function clear(): void
    {
        $this->tokens = [];
    }
}
