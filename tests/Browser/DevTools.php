<?php

declare(strict_types=1);

// Harness copied from gouveatech/ui (MIT, same copyright holder), tests/Browser at e572087; only the namespace changed.

namespace GouveaTech\UiLive\Tests\Browser;

use JsonException;
use RuntimeException;

/** One page session over the Chrome DevTools Protocol (flattened target sessions). */
final class DevTools
{
    private int $nextId = 0;

    /** @var list<array<string, mixed>> */
    private array $events = [];

    private string $sessionId = '';

    private bool $scriptsEnabled = true;

    public function __construct(private readonly WebSocketClient $socket)
    {
    }

    public function openPage(): void
    {
        $target = $this->call('Target.createTarget', ['url' => 'about:blank'], false);
        $attached = $this->call('Target.attachToTarget', ['targetId' => $target['targetId'] ?? '', 'flatten' => true], false);
        $session = $attached['sessionId'] ?? null;
        if (!is_string($session)) {
            throw new RuntimeException('Could not attach to the page target.');
        }
        $this->sessionId = $session;
        foreach (['Page.enable', 'Runtime.enable', 'Log.enable', 'Audits.enable'] as $method) {
            $this->call($method);
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function call(string $method, array $params = [], bool $inSession = true, float $timeout = 30.0): array
    {
        $id = ++$this->nextId;
        $message = ['id' => $id, 'method' => $method, 'params' => (object) $params];
        if ($inSession) {
            $message['sessionId'] = $this->sessionId;
        }
        $this->socket->send(json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $deadline = microtime(true) + $timeout;
        while (microtime(true) < $deadline) {
            $decoded = $this->next(max(0.05, $deadline - microtime(true)));
            if ($decoded === null) {
                continue;
            }
            if (($decoded['id'] ?? null) === $id) {
                if (isset($decoded['error'])) {
                    throw new RuntimeException($method . ' failed: ' . json_encode($decoded['error']));
                }
                $result = $decoded['result'] ?? [];
                return is_array($result) ? self::stringKeys($result) : [];
            }
            if (isset($decoded['method'])) {
                $this->events[] = $decoded;
            }
        }
        throw new RuntimeException($method . ' timed out.');
    }

    /** Evaluate an expression in the page and return its JSON-serialisable value. */
    public function evaluate(string $expression): mixed
    {
        $result = $this->call('Runtime.evaluate', ['expression' => $expression, 'returnByValue' => true, 'awaitPromise' => true]);
        if (isset($result['exceptionDetails'])) {
            throw new RuntimeException('Page evaluation failed: ' . json_encode($result['exceptionDetails']));
        }
        $remote = $result['result'] ?? null;

        return is_array($remote) ? ($remote['value'] ?? null) : null;
    }

    public function navigate(string $url): void
    {
        $this->events = [];
        $this->call('Page.navigate', ['url' => $url]);
        $this->waitFor('Page.loadEventFired');
        $this->settle();
    }

    /** Press a key with real input events (keyDown + keyUp), as a keyboard user would. */
    public function press(string $key, int $modifiers = 0): void
    {
        $codes = [
            'Tab' => ['Tab', 9, "\t"], 'Enter' => ['Enter', 13, "\r"], 'Escape' => ['Escape', 27, ''], ' ' => ['Space', 32, ' '],
            'ArrowRight' => ['ArrowRight', 39, ''], 'ArrowLeft' => ['ArrowLeft', 37, ''], 'ArrowDown' => ['ArrowDown', 40, ''],
            'ArrowUp' => ['ArrowUp', 38, ''], 'Home' => ['Home', 36, ''], 'End' => ['End', 35, ''],
        ];
        [$code, $keyCode, $text] = $codes[$key] ?? throw new RuntimeException('Unsupported key.');
        $base = ['key' => $key, 'code' => $code, 'windowsVirtualKeyCode' => $keyCode, 'nativeVirtualKeyCode' => $keyCode, 'modifiers' => $modifiers];
        $this->call('Input.dispatchKeyEvent', $base + ['type' => $text === '' ? 'rawKeyDown' : 'keyDown', 'text' => $text, 'unmodifiedText' => $text]);
        $this->call('Input.dispatchKeyEvent', $base + ['type' => 'keyUp']);
        $this->settle();
    }

    public function type(string $text): void
    {
        $this->call('Input.insertText', ['text' => $text]);
    }

    /** Enable or disable page scripts (DevTools evaluation keeps working either way). */
    public function scripts(bool $enabled): void
    {
        $this->call('Emulation.setScriptExecutionDisabled', ['value' => !$enabled]);
        $this->scriptsEnabled = $enabled;
    }

    /** Wait briefly for event handlers, transitions and pending navigations to finish. */
    public function settle(): void
    {
        if (!$this->scriptsEnabled) {
            // Page timers and animation frames do not run without scripts; wait in PHP instead.
            usleep(120_000);
            return;
        }
        $this->evaluate('new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(() => setTimeout(resolve, 30))))');
    }

    /** @return array<string, mixed> */
    public function waitFor(string $method, float $timeout = 30.0): array
    {
        $deadline = microtime(true) + $timeout;
        while (true) {
            foreach ($this->events as $index => $event) {
                if (($event['method'] ?? null) === $method && ($event['sessionId'] ?? $this->sessionId) === $this->sessionId) {
                    array_splice($this->events, $index, 1);
                    $params = $event['params'] ?? [];
                    return is_array($params) ? self::stringKeys($params) : [];
                }
            }
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Timed out waiting for ' . $method . '.');
            }
            $decoded = $this->next(max(0.05, $deadline - microtime(true)));
            if ($decoded !== null && isset($decoded['method'])) {
                $this->events[] = $decoded;
            }
        }
    }

    /**
     * Drain pending events and return the console/CSP/exception problems seen since the last navigation.
     *
     * @return list<array{kind: string, text: string}>
     */
    public function problems(): array
    {
        while (($decoded = $this->next(0.05)) !== null) {
            if (isset($decoded['method'])) {
                $this->events[] = $decoded;
            }
        }
        $problems = [];
        foreach ($this->events as $event) {
            $method = $event['method'] ?? '';
            $params = is_array($event['params'] ?? null) ? $event['params'] : [];
            if ($method === 'Runtime.exceptionThrown') {
                $problems[] = ['kind' => 'exception', 'text' => (string) json_encode($params['exceptionDetails'] ?? null)];
            }
            if ($method === 'Log.entryAdded') {
                $entry = is_array($params['entry'] ?? null) ? $params['entry'] : [];
                $text = is_string($entry['text'] ?? null) ? $entry['text'] : '';
                if (($entry['level'] ?? '') === 'error' || stripos($text, 'Content Security Policy') !== false) {
                    $problems[] = ['kind' => stripos($text, 'Content Security Policy') !== false ? 'csp' : 'console', 'text' => $text];
                }
            }
            if ($method === 'Audits.issueAdded') {
                $issue = is_array($params['issue'] ?? null) ? $params['issue'] : [];
                if (($issue['code'] ?? '') === 'ContentSecurityPolicyIssue') {
                    $problems[] = ['kind' => 'csp', 'text' => (string) json_encode($issue['details'] ?? null)];
                }
            }
        }
        $this->events = array_values(array_filter($this->events, static fn (array $event): bool => !in_array($event['method'] ?? '', ['Runtime.exceptionThrown', 'Log.entryAdded', 'Audits.issueAdded'], true)));

        return $problems;
    }

    /** @return ?array<string, mixed> */
    private function next(float $wait): ?array
    {
        $raw = $this->socket->receive($wait);
        if ($raw === null) {
            return null;
        }
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($decoded) ? self::stringKeys($decoded) : null;
    }

    /**
     * @param array<mixed> $array
     * @return array<string, mixed>
     */
    private static function stringKeys(array $array): array
    {
        $result = [];
        foreach ($array as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }
}
