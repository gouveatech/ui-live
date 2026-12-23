<?php

declare(strict_types=1);

// Harness copied from gouveatech/ui (MIT, same copyright holder), tests/Browser at e572087; only the namespace changed.

namespace GouveaTech\UiLive\Tests\Browser;

/** Extracts PHP runtime diagnostic types without retaining request data from the server log. */
final class PhpServerDiagnostics
{
    /** @return list<string> */
    public static function errorTypes(string $output): array
    {
        preg_match_all('/\bPHP\s+(Warning|Notice|Deprecated|Fatal error|Parse error|Uncaught)\s*:/i', $output, $matches);
        $types = array_map(static fn (string $type): string => strtolower($type), $matches[1]);

        return array_values(array_unique($types));
    }
}
