<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Http;

use GouveaTech\UiLive\Exception\InvalidDefinitionException;

/** Hard limits applied to every live submission before any of it is interpreted. */
final class LiveRequestLimits
{
    public function __construct(
        public readonly int $maxBodyBytes = 65536,
        public readonly int $maxFields = 100,
        public readonly int $maxFieldNameBytes = 128,
        public readonly int $maxFieldValueBytes = 8192,
        public readonly int $maxArguments = 16,
    ) {
        if ($maxBodyBytes < 1024 || $maxBodyBytes > 1_048_576) {
            throw new InvalidDefinitionException('maxBodyBytes must be between 1 KiB and 1 MiB.');
        }
        if ($maxFields < 5 || $maxFields > 1000 || $maxFieldNameBytes < 16 || $maxFieldNameBytes > 256
            || $maxFieldValueBytes < 4096 || $maxFieldValueBytes > 65536 || $maxArguments < 0 || $maxArguments > 64) {
            throw new InvalidDefinitionException('Live request limits are out of their allowed ranges.');
        }
    }
}
