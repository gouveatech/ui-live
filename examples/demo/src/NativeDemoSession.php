<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Demo;

use GouveaTech\Security\Csrf\CsrfTokenStoreInterface;
use GouveaTech\Security\Csrf\NativeSessionCsrfTokenStore;
use RuntimeException;

/** Native PHP session for the demo server (HttpOnly, SameSite=Lax cookie; Secure under HTTPS). */
final class NativeDemoSession implements DemoSession
{
    public function __construct()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_name('GTUILIVEDEMO');
            // Host-only cookie (no Domain attribute, whatever php.ini says) and no session cache headers: the
            // application sets Cache-Control itself.
            session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'domain' => '', 'httponly' => true, 'samesite' => 'Lax', 'secure' => ($_SERVER['HTTPS'] ?? '') === 'on']);
            session_cache_limiter('');
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            if (!session_start()) {
                throw new RuntimeException('The demo session could not start.');
            }
        }
    }

    public function get(string $key, string $default): string
    {
        $value = $_SESSION[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    public function set(string $key, string $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function binding(): string
    {
        $id = session_id();

        return 'session:' . ($id === false ? '' : $id);
    }

    public function csrfStore(): CsrfTokenStoreInterface
    {
        return new NativeSessionCsrfTokenStore();
    }
}
