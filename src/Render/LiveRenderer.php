<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Render;

use GouveaTech\Ui\Html\Attributes;
use GouveaTech\Ui\Html\Element;
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\Ui\Render\RenderScope;
use GouveaTech\Ui\Ui;
use GouveaTech\UiLive\Component\LiveComponentInterface;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Http\LiveFailure;
use GouveaTech\UiLive\Security\StateCodec;
use GouveaTech\UiLive\State\Values;

/**
 * Renders a live component as a self-contained, progressively enhanced region:
 *
 *   <div id class="gt-live" data-gt-live="name" data-gt-live-writable data-gt-loading-label data-gt-error-label>
 *     <form method="post" action="<local path>" data-gt-live-form>
 *       hidden: _token, _gt_live, _gt_live_id, _gt_live_state; a hidden default "$refresh" submit button;
 *       the component's own markup (action buttons, writable fields)
 *     </form>
 *     <div class="gt-live__status" role="status" aria-live="polite" data-gt-live-status>…</div>
 *   </div>
 *
 * Without JavaScript the form posts to the page, which processes it with LiveResponder and renders the page
 * again. With the runtime the same form is posted in the background and only this region is morphed.
 *
 * Give the renderer the application's Ui: each component then renders in its own scope whose id prefix is
 * derived from the component id ("lv" + 8 hex digits), so the ids the UI generates inside a component are the
 * same in the full page and in the fragment, and never collide with ids generated elsewhere on the page.
 * Without it, components share the page scope and a fragment may repeat generated ids of the page.
 */
final class LiveRenderer
{
    public const REFRESH = '$refresh';
    public const FIELD_COMPONENT = '_gt_live';
    public const FIELD_ID = '_gt_live_id';
    public const FIELD_STATE = '_gt_live_state';
    public const FIELD_TOKEN = '_token';
    public const DEFAULT_DEBOUNCE_MS = 300;

    private const ID_PATTERN = '/\A[A-Za-z][A-Za-z0-9_-]{0,63}\z/D';

    private readonly LiveMessages $messages;

    public function __construct(
        private readonly StateCodec $codec,
        ?LiveMessages $messages = null,
        private readonly int $debounceMs = self::DEFAULT_DEBOUNCE_MS,
        private readonly ?Ui $ui = null,
    ) {
        if ($debounceMs < 0 || $debounceMs > 5000) {
            throw new InvalidDefinitionException('The debounce must be between 0 and 5000 ms.');
        }
        $this->messages = $messages ?? LiveMessages::forLocale('pt-BR');
    }

    public function messages(): LiveMessages
    {
        return $this->messages;
    }

    /**
     * Mount (initial state from server-side props) and render.
     *
     * @param array<string, mixed> $props
     */
    public function mount(LiveComponentInterface $component, LiveContext $context, RenderScope $scope, string $action, array $props = [], ?string $id = null): TrustedHtml
    {
        $state = Values::of($component->schema(), $component->mount($props, $context));

        return $this->render($component, $state, $context, $scope, $action, $id);
    }

    /** Render a known state (after an action, or a fresh mount after a refused request). */
    public function render(LiveComponentInterface $component, Values $state, LiveContext $context, RenderScope $scope, string $action, ?string $id = null, ?LiveFailure $failure = null): TrustedHtml
    {
        $id ??= self::defaultId($component->name());
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new InvalidDefinitionException('Live component ids must match [A-Za-z][A-Za-z0-9_-]{0,63}.');
        }
        self::assertLocalPath($action);
        if ($context->csrfToken === '') {
            throw new InvalidDefinitionException('Rendering a live component needs the CSRF token in the LiveContext.');
        }
        $scope->claimId($id);
        $own = $this->ui === null ? $scope : $this->ui->scope($scope->theme(), $scope->tenant(), self::idPrefix($id));

        $inner = $component->render(new LiveView($component, $state, $context, $own, $id, $this->messages));
        $hidden = TrustedHtml::join(
            self::hidden(self::FIELD_TOKEN, $context->csrfToken),
            self::hidden(self::FIELD_COMPONENT, $component->name()),
            self::hidden(self::FIELD_ID, $id),
            self::hidden(self::FIELD_STATE, $this->codec->seal($component->name(), $state, $context)),
            // First submit button in tree order: implicit submission (Enter in a field) refreshes, never runs an action.
            Element::render('button', Attributes::of(['type' => 'submit', 'name' => LiveView::ACTION_FIELD, 'value' => self::REFRESH, 'hidden' => true, 'tabindex' => '-1']), $this->messages->get('update')),
        );
        $form = Element::render('form', Attributes::of([
            'class' => 'gt-live__form',
            'method' => 'post',
            'action' => $action,
            'data-gt-live-form' => true,
        ]), TrustedHtml::join($hidden, $inner));

        $status = $failure === null
            ? TrustedHtml::empty()
            : $own->render('alert', ['tone' => LiveMessages::failureTone($failure), 'toneLabel' => $this->messages->toneLabelForFailure($failure), 'message' => $this->messages->forFailure($failure)]);

        $writable = $component->schema()->writable();

        return Element::render('div', Attributes::of([
            'id' => $id,
            'class' => 'gt-live',
            'data-gt-live' => $component->name(),
            'data-gt-live-writable' => $writable === [] ? null : implode(' ', $writable),
            'data-gt-live-debounce' => (string) $this->debounceMs,
            'data-gt-loading-label' => $this->messages->get('loading'),
            'data-gt-error-label' => $this->messages->get('error'),
            'data-gt-expired-label' => $this->messages->get('expired'),
            'data-gt-forbidden-label' => $this->messages->get('forbidden'),
            'data-gt-invalid-label' => $this->messages->get('invalid'),
        ]), TrustedHtml::join(
            $form,
            Element::render('div', Attributes::of(['class' => 'gt-live__status', 'role' => 'status', 'aria-live' => 'polite', 'data-gt-live-status' => true]), $status),
        ));
    }

    /** The UI id prefix of a component's own scope: stable for an id, distinct between ids. */
    public static function idPrefix(string $id): string
    {
        return 'lv' . hash('crc32b', $id);
    }

    public static function defaultId(string $componentName): string
    {
        return 'live-' . str_replace('.', '-', $componentName);
    }

    public static function isValidId(string $id): bool
    {
        return preg_match(self::ID_PATTERN, $id) === 1;
    }

    /** Form actions and frame URLs stay on the same origin: a local absolute path, without scheme or host. */
    public static function assertLocalPath(string $path): void
    {
        if (strlen($path) > 2048 || preg_match('~\A/(?![/\\\\])[^\s\\\\]*\z~D', $path) !== 1 || preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            throw new InvalidDefinitionException('Live form actions must be local absolute paths such as "/orders?page=2".');
        }
    }

    private static function hidden(string $name, string $value): TrustedHtml
    {
        return Element::render('input', Attributes::of(['type' => 'hidden', 'name' => $name, 'value' => $value]));
    }
}
