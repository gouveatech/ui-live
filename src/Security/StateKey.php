<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Security;

use GouveaTech\Security\Crypto\Hmac;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use LogicException;

/**
 * Secret HMAC key of signed live state. Its identifier travels in every token (so keys can rotate); the secret
 * never leaves the server, is redacted from var_dump()/print_r() and refuses serialization.
 */
final class StateKey
{
    private const ID_PATTERN = '/\A[A-Za-z0-9_-]{1,32}\z/D';

    /** @var \Closure(): string */
    private readonly \Closure $secret;

    public function __construct(public readonly string $id, #[\SensitiveParameter] string $secret)
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new InvalidDefinitionException('State key identifiers must match [A-Za-z0-9_-]{1,32}.');
        }
        if (strlen($secret) < Hmac::MIN_KEY_BYTES) {
            throw new InvalidDefinitionException(sprintf('State keys must contain at least %d bytes of secret material.', Hmac::MIN_KEY_BYTES));
        }
        $this->secret = static fn (): string => $secret;
    }

    /** Generate a key with 32 random bytes, e.g. for tests or an application installer. */
    public static function generate(string $id): self
    {
        return new self($id, random_bytes(32));
    }

    public function secret(): string
    {
        return ($this->secret)();
    }

    /** @return array{id: string, secret: string} */
    public function __debugInfo(): array
    {
        return ['id' => $this->id, 'secret' => '[redacted]'];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException('State keys cannot be serialized.');
    }

    /** @param array<string, mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new LogicException('State keys cannot be unserialized.');
    }
}
