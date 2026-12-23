<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Unit\Security;

use GouveaTech\Security\Crypto\Base64Url;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Http\LiveFailure;
use GouveaTech\UiLive\Security\StateCodec;
use GouveaTech\UiLive\Security\StateKey;
use GouveaTech\UiLive\Security\StateKeyring;
use GouveaTech\UiLive\Security\StateRejectedException;
use GouveaTech\UiLive\Security\StateRejection;
use GouveaTech\UiLive\State\Property;
use GouveaTech\UiLive\State\StateSchema;
use GouveaTech\UiLive\State\Values;
use GouveaTech\UiLive\Tests\Support\LiveTestCase;
use GouveaTech\UiLive\Tests\Support\NoteComponent;

final class StateCodecTest extends LiveTestCase
{
    private function open(string $token, ?\GouveaTech\UiLive\Context\LiveContext $context = null, string $component = 'test.note', ?StateSchema $schema = null): Values
    {
        return $this->codec->open($token, $component, $schema ?? (new NoteComponent())->schema(), $context ?? $this->context());
    }

    private function rejection(callable $open): StateRejection
    {
        try {
            $open();
        } catch (StateRejectedException $rejected) {
            return $rejected->reason;
        }
        self::fail('The state was accepted.');
    }

    public function testRoundTripKeepsTypes(): void
    {
        $context = $this->context();
        $token = $this->seal($context, ['title' => 'Olá <b>', 'ratio' => 1.0, 'tags' => ['a'], 'meta' => ['source' => 'x', 'rev' => 2]]);
        $values = $this->open($token, $context);
        self::assertSame('Olá <b>', $values->string('title'));
        self::assertSame(1.0, $values->float('ratio'));
        self::assertSame(['a'], $values->list('tags'));
        self::assertSame(['source' => 'x', 'rev' => 2], $values->shape('meta'));
        self::assertMatchesRegularExpression('/\Av1\.k2\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]{43}\z/D', $token);
    }

    public function testTokenCarriesNoBindingOrSecret(): void
    {
        $context = $this->context(binding: 'session:very-secret-session-id');
        $token = $this->seal($context);
        $payload = Base64Url::decode(explode('.', $token)[2]);
        self::assertStringNotContainsString('very-secret-session-id', $payload);
        self::assertStringNotContainsString(str_repeat('b', 32), $token);
        self::assertSame(['c', 'a', 't', 'iat', 'exp', 'd'], array_keys((array) json_decode($payload, true)));
    }

    public function testTamperingAnyPartIsRejected(): void
    {
        $context = $this->context();
        [$version, $kid, $payload, $mac] = explode('.', $this->seal($context));
        $forged = Base64Url::encode((string) str_replace('"edits":0', '"edits":5', Base64Url::decode($payload)));
        self::assertNotSame($payload, $forged);
        self::assertSame(StateRejection::Signature, $this->rejection(fn () => $this->open("$version.$kid.$forged.$mac", $context)));
        $flipped = $mac[0] === 'A' ? 'B' . substr($mac, 1) : 'A' . substr($mac, 1);
        self::assertSame(StateRejection::Signature, $this->rejection(fn () => $this->open("$version.$kid.$payload.$flipped", $context)));
        self::assertSame(StateRejection::UnknownKey, $this->rejection(fn () => $this->open("$version.k9.$payload.$mac", $context)));
        self::assertSame(StateRejection::Signature, $this->rejection(fn () => $this->open("$version.k1.$payload.$mac", $context)), 'a key id swap needs that key');
        self::assertSame(StateRejection::Version, $this->rejection(fn () => $this->open("v2.$kid.$payload.$mac", $context)));
        self::assertSame(StateRejection::Malformed, $this->rejection(fn () => $this->open('not a token', $context)));
        self::assertSame(StateRejection::Oversized, $this->rejection(fn () => $this->open(str_repeat('a', 4097), $context)));
        self::assertSame(LiveFailure::StateInvalid, StateRejection::Signature->failure());
    }

    public function testStateIsBoundToSessionTenantApplicationAndComponent(): void
    {
        $context = $this->context();
        $token = $this->seal($context);
        self::assertSame(StateRejection::Signature, $this->rejection(fn () => $this->open($token, $this->context(binding: 'session:mallory'))));
        self::assertSame(StateRejection::Tenant, $this->rejection(fn () => $this->open($token, $this->context('other'))));
        self::assertSame(StateRejection::Tenant, $this->rejection(fn () => $this->open($token, $this->context(null))));
        self::assertSame(StateRejection::Application, $this->rejection(fn () => $this->open($token, $this->context(application: 'admin'))));
        self::assertSame(StateRejection::Component, $this->rejection(fn () => $this->open($token, $context, 'test.other')));
        self::assertSame(LiveFailure::ContextMismatch, StateRejection::Tenant->failure());
    }

    public function testExpiryAndClockSanity(): void
    {
        $context = $this->context();
        $token = $this->seal($context);
        $this->clock->advance(599);
        self::assertSame(0, $this->open($token, $context)->int('edits'));
        $this->clock->advance(1);
        self::assertSame(StateRejection::Expired, $this->rejection(fn () => $this->open($token, $context)));
        self::assertSame(LiveFailure::StateExpired, StateRejection::Expired->failure());

        $future = $this->seal($context);
        $this->clock->advance(-200);
        self::assertSame(StateRejection::Malformed, $this->rejection(fn () => $this->open($future, $context)), 'issued in the future beyond the allowed skew');
    }

    public function testRotatedKeysStillOpenButNewTokensUseTheActiveKey(): void
    {
        $context = $this->context();
        $old = new StateCodec(new StateKeyring(new StateKey('k1', str_repeat('a', 32))), $this->clock, 600);
        $token = $old->seal('test.note', $this->state(), $context);
        self::assertSame(0, $this->open($token, $context)->int('edits'));
        self::assertStringStartsWith('v1.k2.', $this->seal($context));
        $retired = new StateCodec(new StateKeyring(new StateKey('k3', str_repeat('c', 32))), $this->clock);
        $this->expectException(StateRejectedException::class);
        $retired->open($token, 'test.note', (new NoteComponent())->schema(), $context);
    }

    public function testSchemaChangesInvalidateOldState(): void
    {
        $context = $this->context();
        $token = $this->codec->seal('test.note', Values::of(new StateSchema(Property::int('legacy')), []), $context);
        self::assertSame(StateRejection::Schema, $this->rejection(fn () => $this->open($token, $context)));
    }

    public function testOversizedStateCannotBeSealed(): void
    {
        $schema = new StateSchema(Property::list('items', Property::string('s', '', 4096), 3));
        $this->expectException(InvalidDefinitionException::class);
        $this->codec->seal('test.note', Values::of($schema, ['items' => [str_repeat('x', 1500), str_repeat('y', 1500), str_repeat('z', 1500)]]), $this->context());
    }

    public function testKeysAreRedactedAndNotSerializable(): void
    {
        $key = new StateKey('k', str_repeat('s', 32));
        self::assertStringNotContainsString(str_repeat('s', 32), print_r($key, true));
        self::assertStringNotContainsString(str_repeat('s', 32), var_export($key->__debugInfo(), true));
        foreach ([static fn () => new StateKey('k', 'short'), static fn () => new StateKey('bad id!', str_repeat('s', 32))] as $bad) {
            try {
                $bad();
                self::fail('A weak or badly named key was accepted.');
            } catch (InvalidDefinitionException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(\LogicException::class);
        serialize($key);
    }

    public function testTtlIsBounded(): void
    {
        $this->expectException(InvalidDefinitionException::class);
        new StateCodec($this->keys, $this->clock, 86401);
    }
}
