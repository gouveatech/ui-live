<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\State;

use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Exception\InvalidStateException;

/**
 * The complete, explicit list of properties of a component state (or of an action's arguments). A value set is
 * valid only when it holds exactly these keys, each satisfying its property: unknown keys are refused, never
 * ignored, so a client can never introduce data the component did not declare.
 */
final class StateSchema
{
    public const MAX_PROPERTIES = 64;

    /** @var array<string, Property> */
    private readonly array $properties;

    public function __construct(Property ...$properties)
    {
        if (count($properties) > self::MAX_PROPERTIES) {
            throw new InvalidDefinitionException('A schema may declare at most 64 properties.');
        }
        $byName = [];
        foreach ($properties as $property) {
            if (isset($byName[$property->name])) {
                throw new InvalidDefinitionException(sprintf('Property "%s" is declared twice.', $property->name));
            }
            $byName[$property->name] = $property;
        }
        $this->properties = $byName;
    }

    public static function empty(): self
    {
        return new self();
    }

    /** @return array<string, Property> */
    public function properties(): array
    {
        return $this->properties;
    }

    public function has(string $name): bool
    {
        return isset($this->properties[$name]);
    }

    public function get(string $name): Property
    {
        return $this->properties[$name] ?? throw new InvalidStateException(sprintf('Unknown property "%s".', self::printable($name)), self::printable($name));
    }

    /** @return list<string> names the browser may update through form fields */
    public function writable(): array
    {
        $names = [];
        foreach ($this->properties as $name => $property) {
            if ($property->writable) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        return array_map(static fn (Property $property): mixed => $property->defaultValue(), $this->properties);
    }

    /**
     * @param array<mixed> $values
     * @param bool $complete true: every declared key must be present (hydration); false: missing keys take their defaults (mount)
     * @return array<string, mixed>
     * @throws InvalidStateException
     */
    public function validate(array $values, bool $complete = true): array
    {
        foreach (array_keys($values) as $key) {
            if (!is_string($key) || !isset($this->properties[$key])) {
                throw new InvalidStateException(sprintf('Unknown property "%s".', self::printable((string) $key)), self::printable((string) $key));
            }
        }
        $result = [];
        foreach ($this->properties as $name => $property) {
            if (!array_key_exists($name, $values)) {
                if ($complete) {
                    throw new InvalidStateException(sprintf('Property "%s" is missing.', $name), $name);
                }
                $result[$name] = $property->defaultValue();
                continue;
            }
            $result[$name] = $property->validate($values[$name]);
        }

        return $result;
    }

    /** A key safe to put in a message: printable ASCII only, truncated. */
    private static function printable(string $key): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_.-]/', '?', substr($key, 0, 64));

        return is_string($clean) ? $clean : '?';
    }
}
