<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Action;

use GouveaTech\UiLive\Exception\InvalidDefinitionException;

/** The explicit, closed set of actions of one component. Lookup is by exact name only. */
final class Actions
{
    public const MAX_ACTIONS = 64;

    /** @var array<string, Action> */
    private readonly array $actions;

    public function __construct(Action ...$actions)
    {
        if (count($actions) > self::MAX_ACTIONS) {
            throw new InvalidDefinitionException('A component may register at most 64 actions.');
        }
        $byName = [];
        foreach ($actions as $action) {
            if (isset($byName[$action->name])) {
                throw new InvalidDefinitionException(sprintf('Action "%s" is registered twice.', $action->name));
            }
            if (!$action->hasPolicy()) {
                throw new InvalidDefinitionException(sprintf('Action "%s" must declare requires($ability) or public().', $action->name));
            }
            $byName[$action->name] = $action;
        }
        $this->actions = $byName;
    }

    public static function none(): self
    {
        return new self();
    }

    public function has(string $name): bool
    {
        return isset($this->actions[$name]);
    }

    public function find(string $name): ?Action
    {
        return $this->actions[$name] ?? null;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->actions);
    }
}
