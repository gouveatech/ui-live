<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Integration\Mvc;

use GouveaTech\Mvc\View\ComponentInterface;
use GouveaTech\Mvc\View\RenderContext;
use GouveaTech\Ui\Render\RenderScope;
use GouveaTech\UiLive\Component\LiveRegistry;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Render\LiveRenderer;

/**
 * MVC template component that mounts a registered live component: $this->component('live', ['component' =>
 * 'demo.counter', 'props' => [...], 'id' => 'counter']). Build one per request (it holds the request's context,
 * UI scope and the page path the live form posts to) and register it in the MVC ComponentRegistry.
 */
final class LiveMvcComponent implements ComponentInterface
{
    public function __construct(
        private readonly LiveRegistry $registry,
        private readonly LiveRenderer $renderer,
        private readonly LiveContext $context,
        private readonly RenderScope $scope,
        private readonly string $action,
    ) {
        LiveRenderer::assertLocalPath($action);
    }

    /**
     * @param array<string, mixed> $properties component (string), props (array<string, mixed>), id (string|null)
     * @param array<string, string> $slots unused
     */
    public function render(RenderContext $context, array $properties, array $slots = []): string
    {
        $name = $properties['component'] ?? null;
        $props = $properties['props'] ?? [];
        $id = $properties['id'] ?? null;
        if (!is_string($name) || !is_array($props) || ($id !== null && !is_string($id))) {
            throw new InvalidDefinitionException('The live MVC component needs "component" (string), optional "props" (array) and "id" (string).');
        }
        $normalized = [];
        foreach ($props as $key => $value) {
            $normalized[(string) $key] = $value;
        }

        return $this->renderer->mount($this->registry->get($name), $this->context, $this->scope, $this->action, $normalized, $id)->toString();
    }
}
