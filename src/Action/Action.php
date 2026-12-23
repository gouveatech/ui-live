<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Action;

use Closure;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\State\Property;
use GouveaTech\UiLive\State\StateSchema;

/**
 * One action a component explicitly exposes to the browser. The browser can only name an action; it can
 * never name a PHP method. Every action must state its authorization policy: requires($ability), checked by
 * the LiveAuthorizerInterface on each call, or public() for actions any holder of a valid signed state may run.
 * Arguments are declared like state properties and validated before the handler runs.
 *
 * Handler: function (Values $state, Values $arguments, LiveContext $context): Values|array<string, mixed>,
 * returning the new state or the changed values (validated again).
 */
final class Action
{
    private const NAME_PATTERN = '/\A[a-z][A-Za-z0-9_-]{0,63}\z/D';

    private function __construct(
        public readonly string $name,
        private readonly Closure $handler,
        public readonly ?string $ability,
        public readonly bool $isPublic,
        public readonly StateSchema $arguments,
    ) {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new InvalidDefinitionException('Action names must match [a-z][A-Za-z0-9_-]{0,63}.');
        }
        if ($ability !== null && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:-]{0,127}\z/D', $ability) !== 1) {
            throw new InvalidDefinitionException('Abilities must match [A-Za-z0-9][A-Za-z0-9._:-]{0,127}.');
        }
    }

    public static function define(string $name, Closure $handler): self
    {
        return new self($name, $handler, null, false, StateSchema::empty());
    }

    /** Authorize every call with this ability (checked by the configured LiveAuthorizerInterface). */
    public function requires(string $ability): self
    {
        $this->assertNoPolicy();

        return new self($this->name, $this->handler, $ability, false, $this->arguments);
    }

    /** Any holder of a valid signed state for this context may run the action (CSRF and signature still apply). */
    public function public(): self
    {
        $this->assertNoPolicy();

        return new self($this->name, $this->handler, null, true, $this->arguments);
    }

    public function arguments(Property ...$arguments): self
    {
        foreach ($arguments as $argument) {
            if ($argument->writable) {
                throw new InvalidDefinitionException('Action arguments are not state; do not declare them writable.');
            }
        }

        return new self($this->name, $this->handler, $this->ability, $this->isPublic, new StateSchema(...$arguments));
    }

    /** A policy is set once: requires(...)->public() must never silently drop a protection. */
    private function assertNoPolicy(): void
    {
        if ($this->hasPolicy()) {
            throw new InvalidDefinitionException(sprintf('Action "%s" already declares its policy.', $this->name));
        }
    }

    public function hasPolicy(): bool
    {
        return $this->isPublic || $this->ability !== null;
    }

    public function handler(): Closure
    {
        return $this->handler;
    }
}
