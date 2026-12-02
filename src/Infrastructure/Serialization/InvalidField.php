<?php

declare(strict_types=1);

namespace App\Infrastructure\Serialization;

final class InvalidField extends \InvalidArgumentException
{
    public static function mustBeString(string $key): self
    {
        return new self(sprintf('"%s" must be a string.', $key));
    }

    public static function mustBeNumber(string $key): self
    {
        return new self(sprintf('"%s" must be a number.', $key));
    }

    public static function mustBeWholeNumber(string $key): self
    {
        return new self(sprintf('"%s" must be a whole number.', $key));
    }

    public static function mustBeBoolean(string $key): self
    {
        return new self(sprintf('"%s" must be a boolean.', $key));
    }

    /**
     * @param class-string<\BackedEnum> $enumClass
     */
    public static function mustBeOneOf(string $key, string $enumClass): self
    {
        return new self(sprintf(
            '"%s" must be one of "%s".',
            $key,
            implode('", "', array_map(static fn (\BackedEnum $case): string => (string) $case->value, $enumClass::cases())),
        ));
    }

    public static function mustBeListOfStrings(string $key): self
    {
        return new self(sprintf('"%s" must be a list of strings.', $key));
    }

    public static function mustBeObject(string $key): self
    {
        return new self(sprintf('"%s" must be an object.', $key));
    }

    public static function mustBeListOfObjects(string $key): self
    {
        return new self(sprintf('"%s" must be a list of objects.', $key));
    }
}
