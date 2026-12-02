<?php

declare(strict_types=1);

namespace App\Infrastructure\Serialization;

final readonly class Fields
{
    /**
     * @param array<mixed> $values
     */
    private function __construct(
        private array $values,
        private bool $strict,
    ) {
    }

    /**
     * @param array<mixed> $values
     */
    public static function strict(array $values): self
    {
        return new self(
            values: $values,
            strict: true,
        );
    }

    /**
     * @param array<mixed> $values
     */
    public static function lenient(array $values): self
    {
        return new self(
            values: $values,
            strict: false,
        );
    }

    public function has(string $key): bool
    {
        return null !== $this->value($key);
    }

    public function string(string $key): ?string
    {
        $value = $this->value($key);
        if (null === $value) {
            return null;
        }
        if (!is_string($value)) {
            return $this->invalid(InvalidField::mustBeString($key));
        }

        return $value;
    }

    public function float(string ...$keys): ?float
    {
        if (null === $present = $this->firstPresent($keys)) {
            return null;
        }
        [$key, $value] = $present;
        if (null === $number = $this->toNumber($value)) {
            return $this->invalid(InvalidField::mustBeNumber($key));
        }

        return (float) $number;
    }

    public function int(string ...$keys): ?int
    {
        if (null === $present = $this->firstPresent($keys)) {
            return null;
        }
        [$key, $value] = $present;
        $number = $this->toNumber($value);
        if (is_int($number)) {
            return $number;
        }
        if (null === $number || floor($number) !== $number || !$this->fitsInInt($number)) {
            return $this->invalid(InvalidField::mustBeWholeNumber($key));
        }

        return (int) $number;
    }

    public function roundedInt(string ...$keys): ?int
    {
        if (null === $present = $this->firstPresent($keys)) {
            return null;
        }
        [$key, $value] = $present;
        $number = $this->toNumber($value);
        if (is_int($number)) {
            return $number;
        }
        if (null === $number || !$this->fitsInInt(round($number))) {
            return $this->invalid(InvalidField::mustBeNumber($key));
        }

        return (int) round($number);
    }

    public function bool(string $key): ?bool
    {
        $value = $this->value($key);
        if (null === $value || is_bool($value)) {
            return $value;
        }
        $bool = is_int($value) || is_string($value)
            ? filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE)
            : null;

        return $bool ?? $this->invalid(InvalidField::mustBeBoolean($key));
    }

    /**
     * @template T of \BackedEnum
     *
     * @param class-string<T> $enumClass
     *
     * @return T|null
     */
    public function enum(string $key, string $enumClass): ?\BackedEnum
    {
        $value = $this->value($key);
        if (null === $value) {
            return null;
        }
        $case = is_string($value) ? $enumClass::tryFrom($value) : null;

        return $case ?? $this->invalid(InvalidField::mustBeOneOf(
            key: $key,
            enumClass: $enumClass,
        ));
    }

    /**
     * @return list<string>|null
     */
    public function strings(string $key): ?array
    {
        $value = $this->value($key);
        if (null === $value) {
            return null;
        }
        if (!is_array($value)) {
            return $this->invalid(InvalidField::mustBeListOfStrings($key));
        }

        $strings = [];
        foreach ($value as $item) {
            if (!is_string($item)) {
                return $this->invalid(InvalidField::mustBeListOfStrings($key));
            }
            if ('' !== $item = trim($item)) {
                $strings[] = $item;
            }
        }

        return $strings;
    }

    public function fields(string $key): ?self
    {
        $value = $this->value($key);
        if (null === $value) {
            return null;
        }
        if (!is_array($value)) {
            return $this->invalid(InvalidField::mustBeObject($key));
        }

        return new self(
            values: $value,
            strict: $this->strict,
        );
    }

    /**
     * @return list<self>|null
     */
    public function fieldsList(string $key): ?array
    {
        $value = $this->value($key);
        if (null === $value) {
            return null;
        }
        if (!is_array($value)) {
            return $this->invalid(InvalidField::mustBeListOfObjects($key));
        }

        $list = [];
        foreach ($value as $item) {
            if (!is_array($item)) {
                return $this->invalid(InvalidField::mustBeListOfObjects($key));
            }
            $list[] = new self(
                values: $item,
                strict: $this->strict,
            );
        }

        return $list;
    }

    private function value(string $key): mixed
    {
        $value = $this->values[$key] ?? null;
        if (!is_string($value)) {
            return $value;
        }
        $trimmed = trim($value);

        return '' === $trimmed ? null : $trimmed;
    }

    /**
     * @param array<string> $keys
     *
     * @return array{string, mixed}|null
     */
    private function firstPresent(array $keys): ?array
    {
        foreach ($keys as $key) {
            if (null !== $value = $this->value($key)) {
                return [$key, $value];
            }
        }

        return null;
    }

    private function toNumber(mixed $value): int|float|null
    {
        if (is_string($value) && is_numeric($value)) {
            $value += 0;
        }
        if (is_int($value) || (is_float($value) && is_finite($value))) {
            return $value;
        }

        return null;
    }

    private function fitsInInt(float $number): bool
    {
        return $number >= PHP_INT_MIN && $number < PHP_INT_MAX;
    }

    private function invalid(InvalidField $exception): null
    {
        if ($this->strict) {
            throw $exception;
        }

        return null;
    }
}
