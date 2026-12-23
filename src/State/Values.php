<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\State;

use GouveaTech\UiLive\Exception\InvalidStateException;

/**
 * An immutable set of values validated against a StateSchema: a component's state or an action's arguments.
 * Every instance is valid by construction; with() validates the changed entries again.
 */
final class Values
{
    /** @param array<string, mixed> $values */
    private function __construct(private readonly StateSchema $schema, private readonly array $values)
    {
    }

    /**
     * @param array<mixed> $values
     * @param bool $complete true to require every declared key (hydration), false to fill missing keys with defaults
     * @throws InvalidStateException
     */
    public static function of(StateSchema $schema, array $values, bool $complete = false): self
    {
        return new self($schema, $schema->validate($values, $complete));
    }

    public static function defaults(StateSchema $schema): self
    {
        return new self($schema, $schema->defaults());
    }

    public function schema(): StateSchema
    {
        return $this->schema;
    }

    /**
     * A copy with some values changed; each change is validated.
     *
     * @param array<mixed> $changes
     * @throws InvalidStateException
     */
    public function with(array $changes): self
    {
        foreach ($changes as $name => $value) {
            $property = $this->schema->get((string) $name);
            $changes[$name] = $property->validate($value);
        }

        return new self($this->schema, $this->schema->validate(array_replace($this->values, $changes)));
    }

    public function has(string $name): bool
    {
        return $this->schema->has($name);
    }

    public function get(string $name): mixed
    {
        $this->schema->get($name);

        return $this->values[$name] ?? null;
    }

    public function bool(string $name): bool
    {
        $value = $this->get($name);

        return is_bool($value) ? $value : throw self::type($name, 'boolean');
    }

    public function int(string $name): int
    {
        $value = $this->get($name);

        return is_int($value) ? $value : throw self::type($name, 'integer');
    }

    public function float(string $name): float
    {
        $value = $this->get($name);

        return is_float($value) ? $value : throw self::type($name, 'float');
    }

    public function string(string $name): string
    {
        $value = $this->get($name);

        return is_string($value) ? $value : throw self::type($name, 'string');
    }

    public function nullableString(string $name): ?string
    {
        $value = $this->get($name);

        return $value === null || is_string($value) ? $value : throw self::type($name, 'string or null');
    }

    public function nullableInt(string $name): ?int
    {
        $value = $this->get($name);

        return $value === null || is_int($value) ? $value : throw self::type($name, 'integer or null');
    }

    /** @return list<mixed> */
    public function list(string $name): array
    {
        $value = $this->get($name);

        return is_array($value) && array_is_list($value) ? $value : throw self::type($name, 'list');
    }

    /** @return array<string, mixed> */
    public function shape(string $name): array
    {
        $value = $this->get($name);
        if (!is_array($value)) {
            throw self::type($name, 'shape');
        }
        $result = [];
        foreach ($value as $key => $entry) {
            $result[(string) $key] = $entry;
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->values;
    }

    private static function type(string $name, string $expected): InvalidStateException
    {
        return new InvalidStateException(sprintf('Property "%s" is not a %s.', $name, $expected), $name);
    }
}
