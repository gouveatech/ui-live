<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Context;

use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use LogicException;

/**
 * Who and where a live request runs for. Signed state is bound to all of it: the application, the tenant and the
 * binding (the session or authenticated identity). The binding enters the signature only and is never rendered,
 * so it may be secret (e.g. a session identifier) without leaking to the page.
 *
 * Attributes are optional scalar facts (e.g. the user role) for the application's authorizer; they are never
 * rendered or signed.
 */
final class LiveContext
{
    private const APPLICATION_PATTERN = '/\A[A-Za-z0-9._-]{1,64}\z/D';
    private const TENANT_PATTERN = '/\A[A-Za-z0-9._:-]{1,128}\z/D';

    /** @var \Closure(): string */
    private readonly \Closure $binding;

    /** @var array<string, string|int|bool> */
    private readonly array $attributes;

    /** @param array<mixed> $attributes scalar facts keyed by [a-z][A-Za-z0-9_.]{0,63} */
    public function __construct(
        public readonly string $application,
        public readonly ?string $tenant,
        #[\SensitiveParameter] string $binding,
        public readonly string $csrfToken = '',
        array $attributes = [],
    ) {
        if (preg_match(self::APPLICATION_PATTERN, $application) !== 1) {
            throw new InvalidDefinitionException('The application identifier must match [A-Za-z0-9._-]{1,64}.');
        }
        if ($tenant !== null && preg_match(self::TENANT_PATTERN, $tenant) !== 1) {
            throw new InvalidDefinitionException('The tenant identifier must match [A-Za-z0-9._:-]{1,128}.');
        }
        if ($binding === '' || strlen($binding) > 1024) {
            throw new InvalidDefinitionException('The binding must hold 1 to 1024 bytes; use "anonymous" only for public, identity-free state.');
        }
        if (strlen($csrfToken) > 512 || preg_match('/[^\x21-\x7E]/', $csrfToken) === 1) {
            throw new InvalidDefinitionException('The CSRF token must be printable ASCII of at most 512 bytes.');
        }
        $validated = [];
        foreach ($attributes as $key => $value) {
            if (!is_string($key) || preg_match('/\A[a-z][A-Za-z0-9_.]{0,63}\z/D', $key) !== 1) {
                throw new InvalidDefinitionException('Context attribute names must match [a-z][A-Za-z0-9_.]{0,63}.');
            }
            if (!is_string($value) && !is_int($value) && !is_bool($value)) {
                throw new InvalidDefinitionException('Context attributes hold strings, integers or booleans only.');
            }
            $validated[$key] = $value;
        }
        $this->attributes = $validated;
        $this->binding = static fn (): string => $binding;
    }

    public function binding(): string
    {
        return ($this->binding)();
    }

    public function attribute(string $name): string|int|bool|null
    {
        return $this->attributes[$name] ?? null;
    }

    /** @return array<string, string|int|bool> */
    public function attributes(): array
    {
        return $this->attributes;
    }

    public function withCsrfToken(string $token): self
    {
        return new self($this->application, $this->tenant, $this->binding(), $token, $this->attributes);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['application' => $this->application, 'tenant' => $this->tenant, 'binding' => '[redacted]', 'csrfToken' => '[redacted]', 'attributes' => array_keys($this->attributes)];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException('Live contexts cannot be serialized.');
    }

    /** @param array<string, mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new LogicException('Live contexts cannot be unserialized.');
    }
}
