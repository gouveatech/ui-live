<?php

declare(strict_types=1);

// Harness copied from gouveatech/ui (MIT, same copyright holder), tests/Browser at e572087; only the namespace changed.

namespace GouveaTech\UiLive\Tests\Browser;

use RuntimeException;

/**
 * Minimal RFC 6455 client for the Chrome DevTools endpoint on 127.0.0.1. Development tooling only:
 * it is not shipped (tests/ is export-ignored) and the package needs no Node.js or browser at runtime.
 */
final class WebSocketClient
{
    /** @var resource */
    private $socket;

    public function __construct(string $host, int $port, string $path, private readonly float $timeout = 30.0)
    {
        if ($host !== '127.0.0.1') {
            throw new RuntimeException('The DevTools client only connects to the loopback address.');
        }
        $socket = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $error, $timeout);
        if ($socket === false) {
            throw new RuntimeException('DevTools connection failed: ' . $error);
        }
        $this->socket = $socket;
        $key = base64_encode(random_bytes(16));
        $this->write(
            "GET {$path} HTTP/1.1\r\nHost: {$host}:{$port}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
            . "Sec-WebSocket-Key: {$key}\r\nSec-WebSocket-Version: 13\r\n\r\n",
        );
        $headers = '';
        while (!str_contains($headers, "\r\n\r\n")) {
            $headers .= $this->read(1);
            if (strlen($headers) > 16384) {
                throw new RuntimeException('Oversized WebSocket handshake.');
            }
        }
        $accept = base64_encode(sha1($key . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
        if (!str_starts_with($headers, 'HTTP/1.1 101') || stripos($headers, 'Sec-WebSocket-Accept: ' . $accept) === false) {
            throw new RuntimeException('The DevTools endpoint refused the WebSocket upgrade.');
        }
    }

    public function send(string $text): void
    {
        $length = strlen($text);
        $frame = chr(0x81);
        if ($length < 126) {
            $frame .= chr(0x80 | $length);
        } elseif ($length < 65536) {
            $frame .= chr(0x80 | 126) . pack('n', $length);
        } else {
            $frame .= chr(0x80 | 127) . pack('J', $length);
        }
        $mask = random_bytes(4);
        $masked = '';
        for ($i = 0; $i < $length; $i++) {
            $masked .= $text[$i] ^ $mask[$i % 4];
        }
        $this->write($frame . $mask . $masked);
    }

    /** Returns the next text message, or null when nothing arrives before the deadline. */
    public function receive(float $wait): ?string
    {
        $message = '';
        while (true) {
            $read = [$this->socket];
            $write = null;
            $except = null;
            $seconds = (int) floor($wait);
            $micro = (int) (($wait - $seconds) * 1_000_000);
            if ($message === '' && stream_select($read, $write, $except, $seconds, $micro) === 0) {
                return null;
            }
            $header = $this->read(2);
            $opcode = ord($header[0]) & 0x0f;
            $final = (ord($header[0]) & 0x80) !== 0;
            $length = ord($header[1]) & 0x7f;
            if ($length === 126) {
                $unpacked = unpack('n', $this->read(2));
                $length = is_array($unpacked) && is_int($unpacked[1] ?? null) ? $unpacked[1] : 0;
            } elseif ($length === 127) {
                $unpacked = unpack('J', $this->read(8));
                $length = is_array($unpacked) && is_int($unpacked[1] ?? null) ? $unpacked[1] : 0;
            }
            $payload = $length > 0 ? $this->read($length) : '';
            if ($opcode === 0x8) {
                throw new RuntimeException('The DevTools endpoint closed the connection.');
            }
            if ($opcode === 0x9) {
                $this->write(chr(0x8a) . chr(0x80 | strlen($payload)) . "\0\0\0\0" . $payload);
                continue;
            }
            if ($opcode === 0xa) {
                continue;
            }
            $message .= $payload;
            if ($final) {
                return $message;
            }
        }
    }

    public function close(): void
    {
        if (is_resource($this->socket)) {
            @fwrite($this->socket, chr(0x88) . chr(0x80) . "\0\0\0\0");
            fclose($this->socket);
        }
    }

    private function write(string $bytes): void
    {
        $offset = 0;
        while ($offset < strlen($bytes)) {
            $written = fwrite($this->socket, substr($bytes, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('DevTools write failed.');
            }
            $offset += $written;
        }
    }

    private function read(int $length): string
    {
        $data = '';
        $deadline = microtime(true) + $this->timeout;
        while (strlen($data) < $length) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('DevTools read timed out.');
            }
            $chunk = fread($this->socket, max(1, $length - strlen($data)));
            if ($chunk === false || ($chunk === '' && feof($this->socket))) {
                throw new RuntimeException('DevTools connection lost.');
            }
            $data .= $chunk;
        }

        return $data;
    }
}
