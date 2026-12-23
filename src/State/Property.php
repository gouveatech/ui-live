<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\State;

use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Exception\InvalidStateException;

/**
 * One declared value of a live component's state or of an action's arguments.
 *
 * Only booleans, integers, finite floats, bounded UTF-8 strings, enumerations, bounded lists of one item type
 * and fixed shapes of declared fields are representable. Nothing else is ever accepted: no objects, no
 * resources, no free-form maps, no nesting deeper than MAX_DEPTH. Validation is strict: an integer is never
 * coerced from a string or a float, and a rejected value is never echoed in the exception message.
 *
 * Properties are read-only for the browser unless writable() is called: only writable properties may be
 * updated by a submitted form field (protection against mass assignment).
 */
final class Property
{
    public const MAX_DEPTH = 4;
    public const MAX_STRING_BYTES = 4096;
    public const MAX_LIST_ITEMS = 500;
    public const MAX_SHAPE_FIELDS = 32;

    private const NAME_PATTERN = '/\A[a-z][A-Za-z0-9_]{0,63}\z/D';

    /**
     * @param list<string> $choices
     * @param array<string, Property> $fields
     */
    private function __construct(
        public readonly string $name,
        public readonly PropertyType $type,
        private readonly mixed $default,
        public readonly bool $nullable = false,
        public readonly bool $writable = false,
        private readonly ?int $minInt = null,
        private readonly ?int $maxInt = null,
        private readonly ?float $minFloat = null,
        private readonly ?float $maxFloat = null,
        private readonly int $maxLength = 255,
        private readonly ?string $pattern = null,
        private readonly bool $multiline = false,
        private readonly array $choices = [],
        private readonly ?Property $item = null,
        private readonly int $maxItems = 0,
        private readonly array $fields = [],
    ) {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new InvalidDefinitionException('Property names must match [a-z][A-Za-z0-9_]{0,63}.');
        }
    }

    public static function bool(string $name, bool $default = false): self
    {
        return new self($name, PropertyType::Boolean, $default);
    }

    public static function int(string $name, int $default = 0, ?int $min = null, ?int $max = null): self
    {
        if ($min !== null && $max !== null && $min > $max) {
            throw new InvalidDefinitionException('The minimum of an integer property cannot exceed its maximum.');
        }
        $property = new self($name, PropertyType::Integer, $default, minInt: $min, maxInt: $max);
        $property->assertDefault();

        return $property;
    }

    public static function float(string $name, float $default = 0.0, ?float $min = null, ?float $max = null): self
    {
        if (($min !== null && !is_finite($min)) || ($max !== null && !is_finite($max))) {
            throw new InvalidDefinitionException('Float bounds must be finite.');
        }
        if ($min !== null && $max !== null && $min > $max) {
            throw new InvalidDefinitionException('The minimum of a float property cannot exceed its maximum.');
        }
        $property = new self($name, PropertyType::Float, $default, minFloat: $min, maxFloat: $max);
        $property->assertDefault();

        return $property;
    }

    /**
     * @param int $maxLength maximum length in characters (1..4096); strings are also capped at 4096 bytes
     * @param string|null $pattern optional anchored PCRE pattern (with the "u" modifier added when missing)
     * @param bool $multiline whether line breaks and tabs are accepted (other control characters never are)
     */
    public static function string(string $name, string $default = '', int $maxLength = 255, ?string $pattern = null, bool $multiline = false): self
    {
        if ($maxLength < 1 || $maxLength > self::MAX_STRING_BYTES) {
            throw new InvalidDefinitionException('String properties must allow between 1 and 4096 characters.');
        }
        if ($pattern !== null && @preg_match($pattern, '') === false) {
            throw new InvalidDefinitionException('The string property pattern is not a valid regular expression.');
        }
        $property = new self($name, PropertyType::String, $default, maxLength: $maxLength, pattern: $pattern, multiline: $multiline);
        $property->assertDefault();

        return $property;
    }

    /** @param array<mixed> $choices a list of 1 to 256 unique, non-empty UTF-8 strings of at most 128 bytes */
    public static function enum(string $name, array $choices, ?string $default = null): self
    {
        if ($choices === [] || !array_is_list($choices) || count($choices) > 256) {
            throw new InvalidDefinitionException('Enum properties need between 1 and 256 choices.');
        }
        $validated = [];
        foreach ($choices as $choice) {
            if (!is_string($choice) || $choice === '' || strlen($choice) > 128 || preg_match('//u', $choice) !== 1) {
                throw new InvalidDefinitionException('Enum choices must be non-empty UTF-8 strings of at most 128 bytes.');
            }
            $validated[] = $choice;
        }
        if (count(array_unique($validated)) !== count($validated)) {
            throw new InvalidDefinitionException('Enum choices must be unique.');
        }
        $property = new self($name, PropertyType::Enum, $default ?? $validated[0], choices: $validated);
        $property->assertDefault();

        return $property;
    }

    /**
     * A list of at most $maxItems values of one declared item type (the item's name is only used in messages).
     *
     * @param list<mixed> $default
     */
    public static function list(string $name, Property $item, int $maxItems = 50, array $default = []): self
    {
        if ($maxItems < 1 || $maxItems > self::MAX_LIST_ITEMS) {
            throw new InvalidDefinitionException('List properties must allow between 1 and 500 items.');
        }
        if ($item->writable) {
            throw new InvalidDefinitionException('List items cannot be declared writable on their own.');
        }
        $property = new self($name, PropertyType::ListOf, $default, item: $item, maxItems: $maxItems);
        $property->assertDefault();

        return $property;
    }

    /** A fixed structure of declared fields: every field is always present and no other key is accepted. */
    public static function shape(string $name, Property ...$fields): self
    {
        if ($fields === [] || count($fields) > self::MAX_SHAPE_FIELDS) {
            throw new InvalidDefinitionException('Shape properties need between 1 and 32 fields.');
        }
        $byName = [];
        $default = [];
        foreach ($fields as $field) {
            if (isset($byName[$field->name])) {
                throw new InvalidDefinitionException('Shape fields must have unique names.');
            }
            if ($field->writable) {
                throw new InvalidDefinitionException('Shape fields cannot be declared writable on their own.');
            }
            $byName[$field->name] = $field;
            $default[$field->name] = $field->defaultValue();
        }
        $property = new self($name, PropertyType::Shape, $default, fields: $byName);
        $property->assertDefault();

        return $property;
    }

    /** The value may also be null (and may default to null). */
    public function nullable(bool $defaultToNull = false): self
    {
        return $this->copy(nullable: true, default: $defaultToNull ? null : $this->default);
    }

    /**
     * The browser may update this property through a submitted field of the same name. Only scalar properties
     * (bool, int, float, string, enum) can be writable; lists and shapes are changed only by server actions.
     */
    public function writable(): self
    {
        if ($this->type === PropertyType::ListOf || $this->type === PropertyType::Shape) {
            throw new InvalidDefinitionException('Only scalar properties can be writable.');
        }

        return $this->copy(writable: true);
    }

    public function defaultValue(): mixed
    {
        return $this->default;
    }

    /**
     * Validate a value already in its PHP type (from mount, an action or decoded JSON).
     *
     * @throws InvalidStateException
     */
    public function validate(mixed $value, int $depth = 1): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            throw new InvalidStateException('The value is nested too deeply.', $this->name);
        }
        if ($value === null) {
            if ($this->nullable) {
                return null;
            }
            throw $this->invalid('must not be null');
        }

        return match ($this->type) {
            PropertyType::Boolean => is_bool($value) ? $value : throw $this->invalid('must be a boolean'),
            PropertyType::Integer => $this->validateInt($value),
            PropertyType::Float => $this->validateFloat($value),
            PropertyType::String => $this->validateString($value),
            PropertyType::Enum => is_string($value) && in_array($value, $this->choices, true) ? $value : throw $this->invalid('is not one of the declared choices'),
            PropertyType::ListOf => $this->validateList($value, $depth),
            PropertyType::Shape => $this->validateShape($value, $depth),
        };
    }

    /**
     * Convert a submitted form string to this property's type, then validate it. Only scalar properties accept
     * form input; an empty string means null for nullable non-string properties.
     *
     * @throws InvalidStateException
     */
    public function fromInput(string $raw): mixed
    {
        if ($this->type === PropertyType::String) {
            return $this->validate($raw);
        }
        if ($raw === '' && $this->nullable) {
            return null;
        }

        return match ($this->type) {
            PropertyType::Boolean => match ($raw) {
                '1', 'true', 'on' => true,
                '0', 'false', '' => false,
                default => throw $this->invalid('must be a boolean'),
            },
            PropertyType::Integer => preg_match('/\A-?(?:0|[1-9][0-9]{0,18})\z/D', $raw) === 1 && (string) (int) $raw === $raw
                ? $this->validate((int) $raw)
                : throw $this->invalid('must be an integer'),
            PropertyType::Float => preg_match('/\A-?(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,15})?\z/D', $raw) === 1
                ? $this->validate((float) $raw)
                : throw $this->invalid('must be a decimal number'),
            PropertyType::Enum => $this->validate($raw),
            PropertyType::ListOf, PropertyType::Shape => throw $this->invalid('cannot be set from a form field'),
        };
    }

    private function validateInt(mixed $value): int
    {
        if (!is_int($value)) {
            throw $this->invalid('must be an integer');
        }
        if (($this->minInt !== null && $value < $this->minInt) || ($this->maxInt !== null && $value > $this->maxInt)) {
            throw $this->invalid('is out of range');
        }

        return $value;
    }

    private function validateFloat(mixed $value): float
    {
        if (is_int($value)) {
            $value = (float) $value;
        }
        if (!is_float($value) || !is_finite($value)) {
            throw $this->invalid('must be a finite number');
        }
        if (($this->minFloat !== null && $value < $this->minFloat) || ($this->maxFloat !== null && $value > $this->maxFloat)) {
            throw $this->invalid('is out of range');
        }

        return $value;
    }

    private function validateString(mixed $value): string
    {
        if (!is_string($value)) {
            throw $this->invalid('must be a string');
        }
        if (strlen($value) > self::MAX_STRING_BYTES || preg_match('//u', $value) !== 1) {
            throw $this->invalid('must be valid UTF-8 of at most 4096 bytes');
        }
        if (mb_strlen($value, 'UTF-8') > $this->maxLength) {
            throw $this->invalid('is too long');
        }
        $controls = $this->multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (preg_match($controls, $value) === 1) {
            throw $this->invalid('contains control characters');
        }
        if ($this->pattern !== null && $value !== '' && preg_match($this->pattern, $value) !== 1) {
            throw $this->invalid('does not match the expected format');
        }

        return $value;
    }

    /** @return list<mixed> */
    private function validateList(mixed $value, int $depth): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw $this->invalid('must be a list');
        }
        if (count($value) > $this->maxItems) {
            throw $this->invalid('has too many items');
        }
        $item = $this->item ?? throw new InvalidDefinitionException('List property without an item type.');
        $result = [];
        foreach ($value as $entry) {
            $result[] = $item->validate($entry, $depth + 1);
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private function validateShape(mixed $value, int $depth): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw $this->invalid('must be a structure of the declared fields');
        }
        if (array_diff_key($value, $this->fields) !== [] || count($value) !== count($this->fields)) {
            throw $this->invalid('must contain exactly the declared fields');
        }
        $result = [];
        foreach ($this->fields as $name => $field) {
            $result[$name] = $field->validate($value[$name], $depth + 1);
        }

        return $result;
    }

    private function assertDefault(): void
    {
        try {
            $this->validate($this->default);
        } catch (InvalidStateException) {
            throw new InvalidDefinitionException(sprintf('The default of property "%s" does not satisfy its own rules.', $this->name));
        }
    }

    private function invalid(string $rule): InvalidStateException
    {
        return new InvalidStateException(sprintf('Property "%s" %s.', $this->name, $rule), $this->name);
    }

    private function copy(?bool $nullable = null, ?bool $writable = null, mixed $default = self::class): self
    {
        return new self(
            $this->name,
            $this->type,
            $default === self::class ? $this->default : $default,
            $nullable ?? $this->nullable,
            $writable ?? $this->writable,
            $this->minInt,
            $this->maxInt,
            $this->minFloat,
            $this->maxFloat,
            $this->maxLength,
            $this->pattern,
            $this->multiline,
            $this->choices,
            $this->item,
            $this->maxItems,
            $this->fields,
        );
    }
}
