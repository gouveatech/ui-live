<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Demo\Components;

use GouveaTech\Ui\Html\Attributes;
use GouveaTech\Ui\Html\Element;
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\UiLive\Action\Action;
use GouveaTech\UiLive\Action\Actions;
use GouveaTech\UiLive\Component\LiveComponentInterface;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Render\LiveView;
use GouveaTech\UiLive\State\Property;
use GouveaTech\UiLive\State\StateSchema;
use GouveaTech\UiLive\State\Values;

/** Reactive counter: three public actions and one writable property (the step), bounded between 0 and 99. */
final class Counter implements LiveComponentInterface
{
    public const MAX = 99;

    public function name(): string
    {
        return 'demo.counter';
    }

    public function schema(): StateSchema
    {
        return new StateSchema(
            Property::int('count', 0, 0, self::MAX),
            Property::enum('step', ['1', '5', '10'], '1')->writable(),
        );
    }

    public function actions(): Actions
    {
        return new Actions(
            Action::define('increment', static fn (Values $state): array => ['count' => min(self::MAX, $state->int('count') + (int) $state->string('step'))])->public(),
            Action::define('decrement', static fn (Values $state): array => ['count' => max(0, $state->int('count') - (int) $state->string('step'))])->public(),
            Action::define('reset', static fn (): array => ['count' => 0])->public(),
        );
    }

    public function mount(array $props, LiveContext $context): array
    {
        $start = $props['start'] ?? 0;

        return ['count' => is_int($start) ? max(0, min(self::MAX, $start)) : 0];
    }

    public function render(LiveView $view): TrustedHtml
    {
        $state = $view->state();
        $count = $state->int('count');

        return TrustedHtml::join(
            Element::render('p', Attributes::of(['class' => 'demo-counter__value', 'id' => $view->id('value'), 'aria-live' => 'polite']), TrustedHtml::join(
                Element::render('span', Attributes::of(['class' => 'demo-counter__label']), 'Total'),
                Element::render('output', Attributes::of(['class' => 'demo-counter__number', 'data-testid' => 'counter-value']), (string) $count),
            )),
            Element::render('div', Attributes::of(['class' => 'demo-counter__controls']), TrustedHtml::join(
                $view->ui('select', [
                    'name' => 'step',
                    'label' => 'Passo',
                    'value' => $state->string('step'),
                    'options' => [['value' => '1', 'label' => '1'], ['value' => '5', 'label' => '5'], ['value' => '10', 'label' => '10']],
                ]),
                Element::render('div', Attributes::of(['class' => 'demo-actions']), TrustedHtml::join(
                    $view->action('decrement', 'Diminuir', disabled: $count === 0),
                    $view->action('increment', 'Aumentar', variant: 'primary', disabled: $count === self::MAX),
                    $view->action('reset', 'Zerar'),
                )),
            )),
        );
    }
}
