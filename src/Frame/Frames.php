<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Frame;

use GouveaTech\Ui\Html\Attributes;
use GouveaTech\Ui\Html\Element;
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Render\LiveMessages;

/**
 * Renders an HTML frame: a region the runtime replaces with the element of the same data-gt-frame id found in
 * the response to a same-origin link or form inside it (or aimed at it with data-gt-frame-target). Without
 * JavaScript, those links and forms are ordinary navigations, so the page must render the full document.
 *
 * Options: "history" => "advance" (push the URL, so Back/Forward and shared links work) or null (default, the
 * URL does not change); "label" => accessible name (adds role="region"); "tag" => "div" | "section" | "main";
 * "messages" => LiveMessages for the loading and error texts.
 */
final class Frames
{
    public const ATTRIBUTE = 'data-gt-frame';
    private const ID_PATTERN = '/\A[A-Za-z][A-Za-z0-9_-]{0,63}\z/D';

    private function __construct()
    {
    }

    /** @param array{history?: 'advance'|null, label?: string|null, tag?: string, messages?: LiveMessages|null} $options */
    public static function region(string $id, TrustedHtml $content, array $options = []): TrustedHtml
    {
        self::assertId($id);
        $history = $options['history'] ?? null;
        $label = $options['label'] ?? null;
        $tag = $options['tag'] ?? 'div';
        $messages = $options['messages'] ?? LiveMessages::forLocale('pt-BR');
        if (!in_array($tag, ['div', 'section', 'main'], true)) { // runtime guard for callers without static analysis
            throw new InvalidDefinitionException('Frames render as div, section or main.');
        }

        return Element::render($tag, Attributes::of([
            'id' => $id,
            'class' => 'gt-frame',
            self::ATTRIBUTE => $id,
            'data-gt-history' => $history === 'advance' ? 'advance' : null,
            'role' => $label !== null && $tag === 'div' ? 'region' : null,
            'aria-label' => $label,
            'tabindex' => '-1',
            'data-gt-loading-label' => $messages->get('loading'),
            'data-gt-error-label' => $messages->get('error'),
            'data-gt-retry-label' => $messages->get('retry'),
        ]), $content);
    }

    public static function isValidId(string $id): bool
    {
        return preg_match(self::ID_PATTERN, $id) === 1;
    }

    public static function assertId(string $id): void
    {
        if (!self::isValidId($id)) {
            throw new InvalidDefinitionException('Frame ids must match [A-Za-z][A-Za-z0-9_-]{0,63}.');
        }
    }
}
