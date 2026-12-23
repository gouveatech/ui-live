<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Support;

use GouveaTech\Session\Config\SessionConfiguration;
use GouveaTech\Session\Contract\SessionStoreInterface;

/** Minimal in-memory session store: enough for gouveatech/session to start, read and regenerate. */
final class MemorySessionStore implements SessionStoreInterface
{
    private bool $active = false;
    private string $id = '';
    /** @var array<string, mixed> */
    private array $data = [];

    public function start(SessionConfiguration $configuration, ?string $requestedSessionId = null): void
    {
        $this->active = true;
        $this->id = $requestedSessionId ?? bin2hex(random_bytes(16));
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    public function get(string $key): mixed
    {
        return $this->data[$key] ?? null;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($this->data[$key]);
    }

    public function clear(): void
    {
        $this->data = [];
    }

    public function regenerate(): void
    {
        $this->id = bin2hex(random_bytes(16));
    }

    public function destroy(): void
    {
        $this->data = [];
        $this->active = false;
    }

    public function abort(): void
    {
        $this->active = false;
    }

    public function close(): void
    {
        $this->active = false;
    }
}
