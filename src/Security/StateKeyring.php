<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Security;

use GouveaTech\UiLive\Exception\InvalidDefinitionException;

/**
 * The active key (used to sign) plus previous keys still accepted for verification during a rotation.
 * Remove a previous key once every token signed with it has expired (at most the codec TTL).
 */
final class StateKeyring
{
    /** @var array<string, StateKey> */
    private readonly array $keys;

    public function __construct(private readonly StateKey $active, StateKey ...$previous)
    {
        $keys = [$active->id => $active];
        foreach ($previous as $key) {
            if (isset($keys[$key->id])) {
                throw new InvalidDefinitionException('State key identifiers must be unique in a keyring.');
            }
            $keys[$key->id] = $key;
        }
        $this->keys = $keys;
    }

    public function active(): StateKey
    {
        return $this->active;
    }

    public function find(string $id): ?StateKey
    {
        return $this->keys[$id] ?? null;
    }
}
