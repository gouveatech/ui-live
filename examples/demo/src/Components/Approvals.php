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
use GouveaTech\UiLive\Demo\Catalog;
use GouveaTech\UiLive\Exception\InvalidStateException;
use GouveaTech\UiLive\Render\LiveView;
use GouveaTech\UiLive\State\Property;
use GouveaTech\UiLive\State\StateSchema;
use GouveaTech\UiLive\State\Values;

/**
 * Protected action: approving a synthetic order requires the "orders.approve" ability, checked on every call
 * (the demo grants it to the "manager" role only). The order must belong to the current tenant. A real
 * application keeps decisions in its database; the signed list here only keeps the demo self-contained.
 */
final class Approvals implements LiveComponentInterface
{
    public function name(): string
    {
        return 'demo.approvals';
    }

    public function schema(): StateSchema
    {
        return new StateSchema(Property::list('approved', Property::int('order', 1, 1, 9999), 10));
    }

    public function actions(): Actions
    {
        return new Actions(
            Action::define('approve', static function (Values $state, Values $arguments, LiveContext $context): array {
                $order = $arguments->int('order');
                $known = array_column(Catalog::orders((string) $context->tenant), 'id');
                if (!in_array($order, $known, true)) {
                    throw new InvalidStateException('The order does not belong to this tenant.', 'order');
                }
                $approved = $state->list('approved');

                return ['approved' => in_array($order, $approved, true) ? $approved : [...$approved, $order]];
            })->requires('orders.approve')->arguments(Property::int('order', 1, 1, 9999)),
            Action::define('clear', static fn (): array => ['approved' => []])->public(),
        );
    }

    public function mount(array $props, LiveContext $context): array
    {
        return [];
    }

    public function render(LiveView $view): TrustedHtml
    {
        $approved = $view->state()->list('approved');
        $rows = [];
        foreach (Catalog::orders((string) $view->context()->tenant) as $order) {
            $done = in_array($order['id'], $approved, true);
            $rows[] = Element::render('li', Attributes::of(['class' => 'demo-order', 'data-gt-key' => 'order-' . $order['id']]), TrustedHtml::join(
                Element::render('span', Attributes::of(['class' => 'demo-order__label']), $order['label'] . ' · ' . $order['amount']),
                $view->ui('badge', ['label' => $done ? 'Aprovado' : 'Pendente', 'tone' => $done ? 'success' : 'warning']),
                $view->action('approve', $done ? 'Aprovado' : 'Aprovar', ['order' => $order['id']], 'secondary', false, $done),
            ));
        }

        return TrustedHtml::join(
            Element::render('ul', Attributes::of(['class' => 'demo-orders', 'role' => 'list']), TrustedHtml::join(...$rows)),
            Element::render('div', Attributes::of(['class' => 'demo-actions']), $view->action('clear', 'Limpar aprovações')),
        );
    }
}
