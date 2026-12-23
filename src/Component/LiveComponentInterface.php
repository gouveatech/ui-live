<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Component;

use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\UiLive\Action\Actions;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Render\LiveView;
use GouveaTech\UiLive\State\StateSchema;

/**
 * A server-rendered component whose state round-trips through the browser as a signed token.
 *
 * Contract: name() is stable and unique in the registry; schema() declares every state property (only those
 * marked writable may be changed by the browser); actions() is the closed list of callable actions, each with
 * an authorization policy; mount() returns the initial values (missing keys take their defaults); render()
 * returns the inner markup and must escape everything (use the UI components and LiveView helpers). The
 * component must be stateless itself: everything that varies lives in the state or comes from the server.
 */
interface LiveComponentInterface
{
    /** Stable name: [a-z][a-z0-9-]{0,63}, optionally namespaced with one dot ("demo.counter"). */
    public function name(): string;

    public function schema(): StateSchema;

    public function actions(): Actions;

    /**
     * @param array<string, mixed> $props server-side input from the page (never from the browser)
     * @return array<string, mixed>
     */
    public function mount(array $props, LiveContext $context): array;

    public function render(LiveView $view): TrustedHtml;
}
