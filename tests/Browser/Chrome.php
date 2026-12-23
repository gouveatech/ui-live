<?php

declare(strict_types=1);

// Harness copied from gouveatech/ui (MIT, same copyright holder), tests/Browser at e572087; only the namespace changed.

namespace GouveaTech\UiLive\Tests\Browser;

use RuntimeException;

/** Starts headless Chrome (or Edge) with a throw-away profile and the DevTools endpoint on loopback. */
final class Chrome
{
    /** @var resource */
    private $process;

    public readonly DevTools $tools;

    /** @param resource $process */
    private function __construct($process, public readonly string $profile, private readonly WebSocketClient $socket)
    {
        $this->process = $process;
        $this->tools = new DevTools($socket);
    }

    public static function find(): string
    {
        $configured = getenv('GT_CHROME');
        $candidates = is_string($configured) && $configured !== '' ? [$configured] : [
            'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
            'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
            'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
            'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
            '/usr/bin/google-chrome', '/usr/bin/google-chrome-stable', '/usr/bin/chromium', '/usr/bin/chromium-browser',
            '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
        ];
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }
        throw new RuntimeException('Chrome was not found; set GT_CHROME to its executable.');
    }

    public static function launch(string $binary, string $profileRoot): self
    {
        $profile = $profileRoot . DIRECTORY_SEPARATOR . 'profile-' . bin2hex(random_bytes(6));
        if (!mkdir($profile, 0777, true) && !is_dir($profile)) {
            throw new RuntimeException('Cannot create the browser profile directory.');
        }
        $arguments = [
            $binary, '--headless=new', '--remote-debugging-port=0', '--remote-debugging-address=127.0.0.1',
            '--user-data-dir=' . $profile, '--no-first-run', '--no-default-browser-check', '--disable-extensions',
            '--disable-gpu', '--disable-background-networking', '--disable-sync', '--metrics-recording-only',
            '--force-device-scale-factor=1', '--hide-scrollbars', '--lang=pt-BR', 'about:blank',
        ];
        if (PHP_OS_FAMILY === 'Linux') {
            array_splice($arguments, 1, 0, ['--no-sandbox', '--disable-dev-shm-usage']);
        }
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = null;
        try {
            $process = proc_open($arguments, [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pipes);
            if (!is_resource($process)) {
                throw new RuntimeException('Chrome could not be started.');
            }
            $portFile = $profile . DIRECTORY_SEPARATOR . 'DevToolsActivePort';
            $deadline = microtime(true) + 30;
            while (!is_file($portFile) || count(file($portFile) ?: []) < 2) {
                if (microtime(true) > $deadline) {
                    throw new RuntimeException('Chrome did not expose the DevTools port.');
                }
                usleep(100_000);
            }
            $lines = file($portFile, FILE_IGNORE_NEW_LINES) ?: [];
            $socket = new WebSocketClient('127.0.0.1', (int) $lines[0], trim($lines[1] ?? ''));

            return new self($process, $profile, $socket);
        } catch (\Throwable $failure) {
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
            self::removeProfile($profile);

            throw $failure;
        }
    }

    public function browserVersion(): string
    {
        $version = $this->tools->call('Browser.getVersion', [], false);

        return is_string($version['product'] ?? null) ? $version['product'] : 'unknown';
    }

    public function close(): void
    {
        try {
            $this->tools->call('Browser.close', [], false, 5.0);
        } catch (\Throwable) {
        }
        try {
            try {
                $this->socket->close();
            } catch (\Throwable) {
            }
            $deadline = microtime(true) + 10;
            while (microtime(true) < $deadline) {
                $status = proc_get_status($this->process);
                if (!$status['running']) {
                    break;
                }
                usleep(100_000);
            }
            $status = proc_get_status($this->process);
            if ($status['running']) {
                proc_terminate($this->process);
            }
            proc_close($this->process);
        } finally {
            if (!self::removeProfile($this->profile)) {
                throw new RuntimeException('The temporary browser profile could not be removed.');
            }
        }
    }

    private static function removeProfile(string $path): bool
    {
        if (is_link($path) || is_file($path)) {
            if (!file_exists($path) && !is_link($path)) {
                return true;
            }

            return @unlink($path);
        }
        if (!is_dir($path)) {
            return true;
        }
        $entries = @scandir($path);
        if (!is_array($entries)) {
            return false;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (!self::removeProfile($path . DIRECTORY_SEPARATOR . $entry)) {
                return false;
            }
        }

        return @rmdir($path);
    }
}
