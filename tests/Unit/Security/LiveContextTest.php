<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Unit\Security;

use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use PHPUnit\Framework\TestCase;

final class LiveContextTest extends TestCase
{
    public function testSecretsAreRedactedAndTheContextIsNotSerializable(): void
    {
        $context = new LiveContext('app', 'acme', 'session:secret-id', 'csrf-secret', ['role' => 'manager']);
        $dump = print_r($context, true);
        self::assertStringNotContainsString('secret-id', $dump);
        self::assertStringNotContainsString('csrf-secret', $dump);
        self::assertSame('session:secret-id', $context->binding());
        self::assertSame('manager', $context->attribute('role'));
        self::assertNull($context->attribute('missing'));
        self::assertSame('other', $context->withCsrfToken('other')->csrfToken);
        $this->expectException(\LogicException::class);
        serialize($context);
    }

    public function testIdentifiersAndAttributesAreValidated(): void
    {
        foreach ([
            static fn () => new LiveContext('bad app', null, 'b'),
            static fn () => new LiveContext('app', 'bad tenant', 'b'),
            static fn () => new LiveContext('app', null, ''),
            static fn () => new LiveContext('app', null, str_repeat('x', 1025)),
            static fn () => new LiveContext('app', null, 'b', '', ['nested' => ['x']]),
        ] as $build) {
            try {
                $build();
                self::fail('An invalid context was accepted.');
            } catch (InvalidDefinitionException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
