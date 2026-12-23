<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Unit\Component;

use GouveaTech\UiLive\Action\Action;
use GouveaTech\UiLive\Action\Actions;
use GouveaTech\UiLive\Component\LiveRegistry;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Exception\UnknownComponentException;
use GouveaTech\UiLive\State\Property;
use GouveaTech\UiLive\Tests\Support\NoteComponent;
use PHPUnit\Framework\TestCase;

final class RegistryAndActionsTest extends TestCase
{
    public function testRegistrationIsExplicitAndUnique(): void
    {
        $registry = new LiveRegistry(new NoteComponent());
        self::assertTrue($registry->has('test.note'));
        self::assertSame(['test.note'], $registry->names());
        self::assertInstanceOf(NoteComponent::class, $registry->get('test.note'));
        self::assertTrue(LiveRegistry::isValidName('billing.invoice-list'));
        foreach (['Test', 'a.b.c', 'a..b', '-a', 'App\\Note', str_repeat('a', 65)] as $name) {
            self::assertFalse(LiveRegistry::isValidName($name), $name);
        }
        try {
            $registry->get('test.missing');
            self::fail('An unknown component was returned.');
        } catch (UnknownComponentException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(InvalidDefinitionException::class);
        $registry->register(new NoteComponent());
    }

    public function testEveryActionDeclaresAPolicy(): void
    {
        $handler = static fn (): array => [];
        self::assertTrue(Action::define('ok', $handler)->public()->isPublic);
        self::assertSame('notes.edit', Action::define('ok', $handler)->requires('notes.edit')->ability);
        self::assertSame(['a'], array_keys(Action::define('ok', $handler)->public()->arguments(Property::int('a'))->arguments->properties()));
        $actions = new Actions(Action::define('one', $handler)->public(), Action::define('two', $handler)->requires('x.y'));
        self::assertSame(['one', 'two'], $actions->names());
        self::assertNull($actions->find('three'));
        self::assertSame([], Actions::none()->names());
        foreach ([
            static fn () => new Actions(Action::define('nopolicy', $handler)),
            static fn () => new Actions(Action::define('dup', $handler)->public(), Action::define('dup', $handler)->public()),
            static fn () => Action::define('$refresh', $handler),
            static fn () => Action::define('__construct', $handler),
            static fn () => Action::define('Upper', $handler),
            static fn () => Action::define('ok', $handler)->requires('bad ability'),
            static fn () => Action::define('ok', $handler)->public()->requires('x.y'),
            static fn () => Action::define('ok', $handler)->requires('x.y')->public(),
        ] as $bad) {
            try {
                $bad();
                self::fail('An invalid action definition was accepted.');
            } catch (InvalidDefinitionException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
