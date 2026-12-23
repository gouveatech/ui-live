<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Demo;

use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\Ui\Render\RenderScope;

/**
 * Everything one page template needs. Dynamic regions arrive already rendered (TrustedHtml from the UI, the
 * Form Builder or UI Live), so templates only place them and escape plain text through the MVC context.
 */
final class Page
{
    /** @param array<string, TrustedHtml> $blocks */
    public function __construct(
        public readonly RenderScope $scope,
        public readonly string $title,
        public readonly ?string $tenant,
        public readonly string $path,
        public readonly TrustedHtml $head,
        public readonly TrustedHtml $themeForm,
        public readonly bool $lab,
        private readonly array $blocks = [],
    ) {
    }

    public function tenantName(): string
    {
        return $this->tenant === null ? 'UI Live' : Catalog::name($this->tenant);
    }

    public function block(string $name): string
    {
        return isset($this->blocks[$name]) ? $this->blocks[$name]->toString() : '';
    }

    public function has(string $name): bool
    {
        return isset($this->blocks[$name]) && !$this->blocks[$name]->isEmpty();
    }

    /**
     * @param array<string, mixed> $properties
     * @param array<string, TrustedHtml|string> $slots
     */
    public function ui(string $name, array $properties = [], array $slots = []): string
    {
        return $this->scope->render($name, $properties, $slots)->toString();
    }

    /** @return list<array{label: string, href: string, current: bool}> */
    public function navigation(): array
    {
        if ($this->tenant === null) {
            return [];
        }
        $base = '/t/' . $this->tenant;
        $items = [
            ['label' => 'Painel', 'href' => $base, 'current' => $this->path === $base],
            ['label' => 'Clientes', 'href' => $base . '/clientes', 'current' => $this->path === $base . '/clientes'],
            ['label' => 'Contato', 'href' => $base . '/contato', 'current' => $this->path === $base . '/contato'],
        ];
        if ($this->lab) {
            $items[] = ['label' => 'Laboratório', 'href' => $base . '/laboratorio', 'current' => $this->path === $base . '/laboratorio'];
        }

        return $items;
    }
}
