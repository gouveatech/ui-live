<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Component;

use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Exception\UnknownComponentException;

/**
 * Explicit registry of the live components an application exposes. Nothing is discovered automatically and a
 * browser can only address a component registered here, by its exact name.
 */
final class LiveRegistry
{
    private const NAME_PATTERN = '/\A[a-z][a-z0-9-]{0,63}(?:\.[a-z][a-z0-9-]{0,63})?\z/D';

    /** @var array<string, LiveComponentInterface> */
    private array $components = [];

    public function __construct(LiveComponentInterface ...$components)
    {
        foreach ($components as $component) {
            $this->register($component);
        }
    }

    public function register(LiveComponentInterface $component): self
    {
        $name = $component->name();
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new InvalidDefinitionException('Live component names must match [a-z][a-z0-9-]{0,63}, optionally with one ".segment".');
        }
        if (isset($this->components[$name])) {
            throw new InvalidDefinitionException(sprintf('Live component "%s" is registered twice.', $name));
        }
        // Fail fast on definitions: the schema and the action list are built (and validated) once here.
        $component->schema();
        $component->actions();
        $this->components[$name] = $component;

        return $this;
    }

    public function has(string $name): bool
    {
        return isset($this->components[$name]);
    }

    public function get(string $name): LiveComponentInterface
    {
        return $this->components[$name] ?? throw new UnknownComponentException('No live component is registered under this name.');
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->components);
    }

    public static function isValidName(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, $name) === 1;
    }
}
