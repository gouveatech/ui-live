<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Unit\State;

use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Exception\InvalidStateException;
use GouveaTech\UiLive\State\Property;
use GouveaTech\UiLive\State\StateSchema;
use GouveaTech\UiLive\State\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class PropertyTest extends TestCase
{
    /** @return iterable<string, array{Property, mixed}> */
    public static function rejectedValues(): iterable
    {
        yield 'int as string' => [Property::int('n'), '1'];
        yield 'int as float' => [Property::int('n'), 1.0];
        yield 'int above max' => [Property::int('n', 0, 0, 10), 11];
        yield 'bool as int' => [Property::bool('b'), 1];
        yield 'float NaN' => [Property::float('f'), NAN];
        yield 'float infinite' => [Property::float('f'), INF];
        yield 'string too long' => [Property::string('s', '', 3), 'abcd'];
        yield 'string pattern' => [Property::string('s', '', 10, '/\A[a-z]+\z/D'), 'ABC'];
        yield 'string newline in single line' => [Property::string('s'), "a\nb"];
        yield 'string control char' => [Property::string('s', '', 10, null, true), "a\x00b"];
        yield 'string invalid utf-8' => [Property::string('s'), "\xC3\x28"];
        yield 'enum unknown' => [Property::enum('e', ['a', 'b']), 'c'];
        yield 'list too long' => [Property::list('l', Property::int('i'), 2), [1, 2, 3]];
        yield 'list with keys' => [Property::list('l', Property::int('i')), ['x' => 1]];
        yield 'list wrong item' => [Property::list('l', Property::int('i')), [1, 'two']];
        yield 'shape unknown key' => [Property::shape('s', Property::int('a')), ['a' => 1, 'b' => 2]];
        yield 'shape missing key' => [Property::shape('s', Property::int('a'), Property::int('b')), ['a' => 1]];
        yield 'object' => [Property::string('s'), new stdClass()];
        yield 'null when not nullable' => [Property::string('s'), null];
    }

    #[DataProvider('rejectedValues')]
    public function testRejectsValuesOutsideTheDeclaredType(Property $property, mixed $value): void
    {
        $this->expectException(InvalidStateException::class);
        $property->validate($value);
    }

    public function testAcceptsDeclaredValuesWithoutCoercion(): void
    {
        self::assertSame(3, Property::int('n', 0, 0, 5)->validate(3));
        self::assertSame(0.25, Property::float('f', 0.0, 0.0, 1.0)->validate(0.25));
        self::assertSame(1.0, Property::float('f')->validate(1), 'integers widen to float only for float properties');
        self::assertSame("a\nb", Property::string('s', '', 10, null, true)->validate("a\nb"));
        self::assertSame(['x', 'y'], Property::list('l', Property::enum('e', ['x', 'y']))->validate(['x', 'y']));
        self::assertNull(Property::string('s')->nullable()->validate(null));
        self::assertSame(['a' => 1], Property::shape('s', Property::int('a'))->validate(['a' => 1]));
    }

    public function testNestingDepthIsBounded(): void
    {
        $deep = Property::list('a', Property::list('b', Property::list('c', Property::list('d', Property::int('e')))));
        $this->expectException(InvalidStateException::class);
        $deep->validate([[[[[1]]]]], 2);
    }

    public function testFormInputIsConvertedStrictly(): void
    {
        self::assertSame(42, Property::int('n', 0, 0, 100)->fromInput('42'));
        self::assertSame(-3, Property::int('n', 0, -5, 5)->fromInput('-3'));
        self::assertTrue(Property::bool('b')->fromInput('1'));
        self::assertFalse(Property::bool('b')->fromInput('0'));
        self::assertTrue(Property::bool('b')->fromInput('on'), 'the default value of a checked checkbox');
        self::assertFalse(Property::bool('b')->fromInput(''), 'an unchecked checkbox sent through a hidden field');
        self::assertSame(0.5, Property::float('f', 0.0, 0.0, 1.0)->fromInput('0.5'));
        self::assertSame('b', Property::enum('e', ['a', 'b'])->fromInput('b'));
        foreach ([[Property::int('n'), '4.0'], [Property::int('n'), ' 4'], [Property::int('n'), '0x10'], [Property::int('n'), '1e3'], [Property::bool('b'), 'yes'], [Property::float('f'), 'NaN'], [Property::int('n'), '99999999999999999999']] as [$property, $raw]) {
            try {
                $property->fromInput($raw);
                self::fail('Accepted ' . var_export($raw, true));
            } catch (InvalidStateException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testListAndShapeAreNeverWritableFromForms(): void
    {
        $this->expectException(InvalidDefinitionException::class);
        Property::list('l', Property::int('i'))->writable();
    }

    public function testDefinitionsAreValidated(): void
    {
        foreach ([
            static fn () => Property::int('Bad'),
            static fn () => Property::int('n', 5, 0, 3),
            static fn () => Property::int('n', 0, 5, 1),
            static fn () => Property::string('s', '', 5000),
            static fn () => Property::enum('e', []),
            static fn () => Property::enum('e', ['a', 'a']),
            static fn () => Property::list('l', Property::int('i'), 501),
            static fn () => Property::string('s', '', 10, '/(/'),
        ] as $define) {
            try {
                $define();
                self::fail('A bad definition was accepted.');
            } catch (InvalidDefinitionException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testSchemaRejectsUnknownAndMissingKeys(): void
    {
        $schema = new StateSchema(Property::int('a'), Property::string('b')->writable());
        self::assertSame(['b'], $schema->writable());
        self::assertSame(['a' => 0, 'b' => ''], $schema->defaults());
        self::assertSame(['a' => 1, 'b' => ''], $schema->validate(['a' => 1], false));
        foreach ([[['a' => 1, 'c' => 2], false], [['a' => 1], true], [[0 => 1], false]] as [$values, $complete]) {
            try {
                $schema->validate($values, $complete);
                self::fail('Accepted ' . json_encode($values));
            } catch (InvalidStateException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(InvalidDefinitionException::class);
        new StateSchema(Property::int('a'), Property::int('a'));
    }

    public function testValuesAreImmutableAndTyped(): void
    {
        $schema = new StateSchema(Property::int('a', 1), Property::string('b', 'x')->nullable(), Property::list('c', Property::int('i')));
        $values = Values::of($schema, []);
        $changed = $values->with(['a' => 2]);
        self::assertSame(1, $values->int('a'));
        self::assertSame(2, $changed->int('a'));
        self::assertSame('x', $changed->nullableString('b'));
        self::assertSame([], $changed->list('c'));
        $this->expectException(InvalidStateException::class);
        $values->with(['unknown' => 1]);
    }
}
