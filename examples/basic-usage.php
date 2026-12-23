<?php

declare(strict_types=1);

/*
 * Minimal UI Live round trip with only the required packages, no HTTP server and no browser: a component is
 * rendered, the browser's submission is simulated from the rendered hidden fields, the processor verifies the
 * signed state and runs the action, and the new state is rendered again. Tampering and a forbidden action are
 * refused. Synthetic data only. Run: php examples/basic-usage.php
 */

use GouveaTech\Ui\Html\Attributes;
use GouveaTech\Ui\Html\Element;
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\Ui\Ui;
use GouveaTech\UiLive\Action\Action;
use GouveaTech\UiLive\Action\Actions;
use GouveaTech\UiLive\Authorization\CallbackAuthorizer;
use GouveaTech\UiLive\Component\LiveComponentInterface;
use GouveaTech\UiLive\Component\LiveRegistry;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Http\LiveFailure;
use GouveaTech\UiLive\Http\LiveProcessor;
use GouveaTech\UiLive\Http\LiveRequestLimits;
use GouveaTech\UiLive\Http\LiveSubmission;
use GouveaTech\UiLive\Exception\LiveRequestException;
use GouveaTech\UiLive\Render\LiveRenderer;
use GouveaTech\UiLive\Render\LiveView;
use GouveaTech\UiLive\Security\StateCodec;
use GouveaTech\UiLive\Security\StateKey;
use GouveaTech\UiLive\Security\StateKeyring;
use GouveaTech\UiLive\State\Property;
use GouveaTech\UiLive\State\StateSchema;
use GouveaTech\UiLive\State\Values;

$autoload = is_file(__DIR__ . '/../vendor/autoload.php') ? __DIR__ . '/../vendor/autoload.php' : __DIR__ . '/../../../autoload.php';
require $autoload;

final class LikesComponent implements LiveComponentInterface
{
    public function name(): string
    {
        return 'example.likes';
    }

    public function schema(): StateSchema
    {
        return new StateSchema(Property::int('likes', 0, 0, 1000), Property::bool('locked'));
    }

    public function actions(): Actions
    {
        return new Actions(
            Action::define('like', static fn (Values $state): array => ['likes' => min(1000, $state->int('likes') + 1)])->public(),
            Action::define('lock', static fn (): array => ['locked' => true])->requires('likes.lock'),
        );
    }

    public function mount(array $props, LiveContext $context): array
    {
        return ['likes' => 3];
    }

    public function render(LiveView $view): TrustedHtml
    {
        $state = $view->state();

        return TrustedHtml::join(
            Element::render('p', Attributes::of(['class' => 'likes']), $state->int('likes') . ' curtidas' . ($state->bool('locked') ? ' (travado)' : '')),
            $view->action('like', 'Curtir', variant: 'primary'),
            $view->action('lock', 'Travar'),
        );
    }
}

/** The hidden fields and an action, as the browser would post them from the rendered form. */
function submission(string $html, string $action): string
{
    preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', $html, $matches, PREG_SET_ORDER);
    $fields = [];
    foreach ($matches as $match) {
        $fields[$match[1]] = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5);
    }
    $fields['_gt_live_action'] = $action;

    return http_build_query($fields, '', '&', PHP_QUERY_RFC1738);
}

// The secret comes from configuration in an application; it is never sent to the browser.
$keys = new StateKeyring(new StateKey('k1', random_bytes(32)));
$codec = new StateCodec($keys);
$registry = new LiveRegistry(new LikesComponent());
$renderer = new LiveRenderer($codec);
$processor = new LiveProcessor($registry, $codec, new CallbackAuthorizer(static fn (LiveContext $context, string $ability): bool => $context->attribute('role') === 'editor'));
$scope = Ui::create()->scope();
$context = new LiveContext('example-app', 'tenant-a', 'session:example-visitor', 'example-csrf-token', ['role' => 'viewer']);
$component = $registry->get('example.likes');

$html = $renderer->render($component, Values::of($component->schema(), $component->mount([], $context)), $context, $scope, '/likes', 'likes')->toString();
echo "1. rendered: ", str_contains($html, '3 curtidas') ? 'ok' : 'FAIL', PHP_EOL;

$result = $processor->process(LiveSubmission::parse(submission($html, 'like'), new LiveRequestLimits()), $context);
// A new request renders in a new scope: element ids are unique per response.
$after = $renderer->render($result->component, $result->state, $context, Ui::create()->scope(), '/likes', $result->id)->toString();
echo "2. like action: ", $result->state->int('likes') === 4 && str_contains($after, '4 curtidas') ? 'ok' : 'FAIL', PHP_EOL;

$checks = [
    '3. tampered state refused' => [str_replace('_state" value="v1.', '_state" value="v1.x', $html), 'like', LiveFailure::StateInvalid],
    '4. forbidden action refused' => [$html, 'lock', LiveFailure::Forbidden],
    '5. undeclared method refused' => [$html, 'render', LiveFailure::UnknownAction],
];
$failed = false;
foreach ($checks as $label => [$page, $action, $expected]) {
    try {
        $processor->process(LiveSubmission::parse(submission($page, $action), new LiveRequestLimits()), $context);
        $outcome = null;
    } catch (LiveRequestException $refused) {
        $outcome = $refused->failure;
    }
    echo $label, ': ', $outcome === $expected ? 'ok' : 'FAIL', PHP_EOL;
    $failed = $failed || $outcome !== $expected;
}
$otherTenant = new LiveContext('example-app', 'tenant-b', 'session:example-visitor', 'example-csrf-token', ['role' => 'editor']);
try {
    $processor->process(LiveSubmission::parse(submission($html, 'like'), new LiveRequestLimits()), $otherTenant);
    $isolated = false;
} catch (LiveRequestException $refused) {
    $isolated = $refused->failure === LiveFailure::ContextMismatch;
}
echo '6. other tenant refused: ', $isolated ? 'ok' : 'FAIL', PHP_EOL;
exit($failed || !$isolated || $result->state->int('likes') !== 4 ? 1 : 0);
