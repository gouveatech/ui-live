<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Support;

use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\UiLive\Action\Action;
use GouveaTech\UiLive\Action\Actions;
use GouveaTech\UiLive\Component\LiveComponentInterface;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Exception\InvalidStateException;
use GouveaTech\UiLive\Render\LiveView;
use GouveaTech\UiLive\State\Property;
use GouveaTech\UiLive\State\StateSchema;
use GouveaTech\UiLive\State\Values;

/**
 * Test component with every property kind: a writable title (escaped on output), a server-only owner and
 * counter, tags, a shape and a protected action.
 */
final class NoteComponent implements LiveComponentInterface
{
    /** @var list<array{string, string}> */
    public static array $calls = [];

    public function name(): string
    {
        return 'test.note';
    }

    public function schema(): StateSchema
    {
        return new StateSchema(
            Property::string('title', 'Sem título', 80)->writable(),
            Property::enum('color', ['blue', 'green'], 'blue')->writable(),
            Property::bool('pinned')->writable(),
            Property::int('owner', 1, 1, 1000),
            Property::int('edits', 0, 0, 5),
            Property::float('ratio', 0.5, 0.0, 1.0),
            Property::list('tags', Property::string('tag', '', 20, '/\A[a-z]+\z/D'), 3),
            Property::shape('meta', Property::string('source', 'test', 20), Property::int('rev', 0, 0, 99))->nullable(),
        );
    }

    public function actions(): Actions
    {
        return new Actions(
            Action::define('edit', static function (Values $state, Values $arguments, LiveContext $context): array {
                self::$calls[] = ['edit', (string) $context->tenant];

                return ['edits' => $state->int('edits') + 1];
            })->public(),
            Action::define('tag', static fn (Values $state, Values $arguments): array => ['tags' => [...$state->list('tags'), $arguments->string('name')]])
                ->public()
                ->arguments(Property::string('name', '', 20, '/\A[a-z]+\z/D')),
            Action::define('transfer', static function (Values $state, Values $arguments): array {
                self::$calls[] = ['transfer', (string) $arguments->int('to')];

                return ['owner' => $arguments->int('to')];
            })->requires('notes.transfer')->arguments(Property::int('to', 1, 1, 1000)),
            Action::define('broken', static function (): array {
                throw new InvalidStateException('Limit reached.', 'edits');
            })->public(),
            Action::define('replace', static fn (Values $state): Values => Values::of($state->schema(), ['title' => 'Novo'] + $state->toArray(), true))->public(),
        );
    }

    public function mount(array $props, LiveContext $context): array
    {
        $title = $props['title'] ?? null;

        return is_string($title) ? ['title' => $title] : [];
    }

    public function render(LiveView $view): TrustedHtml
    {
        return TrustedHtml::join(
            TrustedHtml::fromTrustedSource('<p class="note-title">'),
            TrustedHtml::text($view->state()->string('title')),
            TrustedHtml::fromTrustedSource('</p>'),
            $view->ui('input', ['name' => 'title', 'label' => 'Título', 'value' => $view->state()->string('title')]),
            $view->action('edit', 'Editar', [], 'primary'),
            $view->action('tag', 'Marcar', ['name' => 'urgente']),
        );
    }

    /** Public on purpose: it must never be reachable through the payload. */
    public function dangerous(): never
    {
        throw new \LogicException('Called through the payload.');
    }
}
