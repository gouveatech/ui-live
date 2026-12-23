<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Render;

use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\Ui\Render\RenderScope;
use GouveaTech\UiLive\Component\LiveComponentInterface;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Exception\InvalidStateException;
use GouveaTech\UiLive\State\PropertyType;
use GouveaTech\UiLive\State\Values;

/** What a component sees while rendering: its state, the context, the UI scope and safe control helpers. */
final class LiveView
{
    public const ACTION_FIELD = '_gt_live_action';

    public function __construct(
        private readonly LiveComponentInterface $component,
        private readonly Values $state,
        private readonly LiveContext $context,
        private readonly RenderScope $scope,
        private readonly string $rootId,
        private readonly LiveMessages $messages,
    ) {
    }

    public function state(): Values
    {
        return $this->state;
    }

    public function context(): LiveContext
    {
        return $this->context;
    }

    public function scope(): RenderScope
    {
        return $this->scope;
    }

    public function messages(): LiveMessages
    {
        return $this->messages;
    }

    /**
     * Render a UI component (the same registry, theme and tenant as the page).
     *
     * @param array<mixed> $properties
     * @param array<mixed> $slots strings are escaped; TrustedHtml is inserted as is
     */
    public function ui(string $name, array $properties = [], array $slots = []): TrustedHtml
    {
        return $this->scope->render($name, $properties, $slots);
    }

    /** An element id unique to this component instance: "<root id>-<suffix>". */
    public function id(string $suffix): string
    {
        if (preg_match('/\A[A-Za-z0-9_-]{1,48}\z/D', $suffix) !== 1) {
            throw new InvalidDefinitionException('Id suffixes must match [A-Za-z0-9_-]{1,48}.');
        }

        return $this->rootId . '-' . $suffix;
    }

    /**
     * A submit button that runs a registered action, rendered with the UI "button" component. It works without
     * JavaScript (the enclosing live form posts it) and with the runtime (submitted in the background).
     *
     * @param array<string, string|int|float|bool> $arguments validated now against the action's declared arguments
     */
    public function action(string $name, string $label, array $arguments = [], string $variant = 'secondary', bool $fullWidth = false, bool $disabled = false): TrustedHtml
    {
        $action = $this->component->actions()->find($name) ?? throw new InvalidDefinitionException(sprintf('Action "%s" is not registered by this component.', $name));
        try {
            $validated = $action->arguments->validate($arguments, false);
        } catch (InvalidStateException $exception) {
            throw new InvalidDefinitionException('Invalid arguments for action "' . $name . '": ' . $exception->getMessage(), 0, $exception);
        }
        $pairs = [];
        foreach ($validated as $key => $value) {
            $type = $action->arguments->get($key)->type;
            if ($type === PropertyType::ListOf || $type === PropertyType::Shape) {
                throw new InvalidDefinitionException('Action buttons accept scalar arguments only.');
            }
            if ($value === null) {
                continue;
            }
            $pairs[] = rawurlencode($key) . '=' . rawurlencode(match (true) {
                is_bool($value) => $value ? '1' : '0',
                is_float($value) => self::decimal($value),
                is_int($value), is_string($value) => (string) $value,
                default => throw new InvalidDefinitionException('Unsupported argument value.'),
            });
        }

        return $this->scope->render('button', [
            'label' => $label,
            'type' => 'submit',
            'variant' => $variant === 'primary' ? 'primary' : 'secondary',
            'name' => self::ACTION_FIELD,
            'value' => $pairs === [] ? $name : $name . '?' . implode('&', $pairs),
            'fullWidth' => $fullWidth,
            'disabled' => $disabled,
        ]);
    }

    /**
     * A visible "update" button that submits the writable fields without running an action. Needed without
     * JavaScript; with the runtime, writable fields update by themselves and this button stays as a fallback.
     */
    public function refresh(?string $label = null): TrustedHtml
    {
        return $this->scope->render('button', [
            'label' => $label ?? $this->messages->get('update'),
            'type' => 'submit',
            'variant' => 'secondary',
            'name' => self::ACTION_FIELD,
            'value' => LiveRenderer::REFRESH,
        ]);
    }

    private static function decimal(float $value): string
    {
        $text = rtrim(rtrim(sprintf('%.15F', $value), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }
}
