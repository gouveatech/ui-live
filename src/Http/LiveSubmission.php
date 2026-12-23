<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Http;

use GouveaTech\UiLive\Component\LiveRegistry;
use GouveaTech\UiLive\Exception\LiveRequestException;
use GouveaTech\UiLive\Render\LiveRenderer;
use GouveaTech\UiLive\Render\LiveView;

/**
 * A parsed live form submission. Built only by parse(), which accepts the exact wire format the renderer
 * produces: application/x-www-form-urlencoded, flat fields, each field at most once, nothing else.
 */
final class LiveSubmission
{
    private const ARGUMENT_NAME = '/\A[a-z][A-Za-z0-9_]{0,63}\z/D';
    private const ACTION_NAME = '/\A[a-z][A-Za-z0-9_-]{0,63}\z/D';

    /**
     * @param array<string, string> $arguments raw argument strings from the action button
     * @param array<string, string> $updates raw values of submitted non-reserved fields
     */
    private function __construct(
        public readonly string $component,
        public readonly string $id,
        public readonly string $state,
        public readonly string $action,
        public readonly array $arguments,
        public readonly array $updates,
        public readonly ?string $csrfToken,
    ) {
    }

    /** @throws LiveRequestException */
    public static function parse(string $body, LiveRequestLimits $limits): self
    {
        if (strlen($body) > $limits->maxBodyBytes) {
            throw new LiveRequestException(LiveFailure::PayloadTooLarge);
        }
        $fields = self::fields($body, $limits);
        $component = self::take($fields, LiveRenderer::FIELD_COMPONENT);
        $id = self::take($fields, LiveRenderer::FIELD_ID);
        $state = self::take($fields, LiveRenderer::FIELD_STATE);
        $action = self::take($fields, LiveView::ACTION_FIELD) ?? LiveRenderer::REFRESH;
        $token = self::take($fields, LiveRenderer::FIELD_TOKEN);
        if ($component === null || $id === null || $state === null || !LiveRegistry::isValidName($component) || !LiveRenderer::isValidId($id)) {
            throw new LiveRequestException(LiveFailure::Malformed);
        }
        [$actionName, $arguments] = self::action($action, $limits);
        foreach (array_keys($fields) as $name) {
            if (str_starts_with($name, '_')) {
                throw new LiveRequestException(LiveFailure::Malformed);
            }
        }

        return new self($component, $id, $state, $actionName, $arguments, $fields, $token);
    }

    /**
     * The body as fields. Brackets (PHP array syntax) and repeated names are refused instead of being
     * silently merged or overwritten.
     *
     * @return array<string, string>
     */
    private static function fields(string $body, LiveRequestLimits $limits): array
    {
        if ($body === '') {
            throw new LiveRequestException(LiveFailure::Malformed);
        }
        $pairs = explode('&', $body);
        if (count($pairs) > $limits->maxFields) {
            throw new LiveRequestException(LiveFailure::PayloadTooLarge);
        }
        $fields = [];
        foreach ($pairs as $pair) {
            if ($pair === '') {
                continue;
            }
            $position = strpos($pair, '=');
            $name = urldecode($position === false ? $pair : substr($pair, 0, $position));
            $value = $position === false ? '' : urldecode(substr($pair, $position + 1));
            if ($name === '' || strlen($name) > $limits->maxFieldNameBytes || strlen($value) > $limits->maxFieldValueBytes) {
                throw new LiveRequestException(LiveFailure::PayloadTooLarge);
            }
            if (preg_match('/\A[A-Za-z0-9_]+\z/D', $name) !== 1 || preg_match('//u', $value) !== 1 || array_key_exists($name, $fields)) {
                throw new LiveRequestException(LiveFailure::Malformed);
            }
            $fields[$name] = $value;
        }

        return $fields;
    }

    /** @param array<string, string> $fields */
    private static function take(array &$fields, string $name): ?string
    {
        $value = $fields[$name] ?? null;
        unset($fields[$name]);

        return $value;
    }

    /** @return array{0: string, 1: array<string, string>} */
    private static function action(string $value, LiveRequestLimits $limits): array
    {
        if ($value === LiveRenderer::REFRESH) {
            return [$value, []];
        }
        $position = strpos($value, '?');
        $name = $position === false ? $value : substr($value, 0, $position);
        if (preg_match(self::ACTION_NAME, $name) !== 1) {
            throw new LiveRequestException(LiveFailure::UnknownAction);
        }
        $arguments = [];
        if ($position !== false) {
            $query = substr($value, $position + 1);
            $pairs = $query === '' ? [] : explode('&', $query);
            if (count($pairs) > $limits->maxArguments) {
                throw new LiveRequestException(LiveFailure::PayloadTooLarge);
            }
            foreach ($pairs as $pair) {
                $parts = explode('=', $pair, 2);
                $key = rawurldecode($parts[0]);
                if (count($parts) !== 2 || preg_match(self::ARGUMENT_NAME, $key) !== 1 || array_key_exists($key, $arguments)) {
                    throw new LiveRequestException(LiveFailure::Malformed);
                }
                $argument = rawurldecode($parts[1]);
                if (preg_match('//u', $argument) !== 1) {
                    throw new LiveRequestException(LiveFailure::Malformed);
                }
                $arguments[$key] = $argument;
            }
        }

        return [$name, $arguments];
    }
}
