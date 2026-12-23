<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Demo;

use GouveaTech\UiLive\Security\StateKey;
use GouveaTech\UiLive\Security\StateKeyring;
use RuntimeException;

/**
 * State keys of the demo. A real application reads its secret from its secret store (environment, vault);
 * the demo keeps a random local key outside the public directory so that restarts keep sessions valid.
 */
final class DemoKeys
{
    private function __construct()
    {
    }

    public static function load(string $directory): StateKeyring
    {
        $secret = getenv('GT_UI_LIVE_DEMO_SECRET');
        if (is_string($secret) && strlen($secret) >= 32) {
            return new StateKeyring(new StateKey('demo-env', $secret));
        }
        $file = $directory . '/state.key';
        if (!is_file($file)) {
            if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new RuntimeException('The demo key directory could not be created.');
            }
            $written = @file_put_contents($file, bin2hex(random_bytes(32)), LOCK_EX | FILE_APPEND);
            if ($written === false) {
                throw new RuntimeException('The demo key could not be written.');
            }
        }
        $stored = file_get_contents($file);
        if ($stored === false || preg_match('/\A[0-9a-f]{64}/', $stored, $match) !== 1) {
            throw new RuntimeException('The demo key file is invalid.');
        }

        return new StateKeyring(new StateKey('demo-local', $match[0]));
    }
}
