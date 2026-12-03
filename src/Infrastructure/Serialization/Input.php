<?php

declare(strict_types=1);

namespace App\Infrastructure\Serialization;

final readonly class Input
{
    /**
     * @param array<mixed> $values
     */
    private function __construct(
        private array $values,
    ) {
    }

    /**
     * @param array<mixed> $values
     */
    public static function from(array $values): self
    {
        return new self($values);
    }

    public function has(string $key): bool
    {
        return null !== $this->value($key);
    }

    /**
     * @return non-empty-string|null
     */
    public function string(string $key): ?string
    {
        $value = $this->value($key);

        return is_string($value) && '' !== $value ? $value : null;
    }

    public function float(string $key): ?float
    {
        $number = $this->number($key);

        return null === $number ? null : (float) $number;
    }

    public function int(string $key): ?int
    {
        $number = $this->number($key);
        if (!is_float($number)) {
            return $number;
        }
        if (floor($number) !== $number || $number < PHP_INT_MIN || $number >= PHP_INT_MAX) {
            return null;
        }

        return (int) $number;
    }

    public function roundedInt(string $key): ?int
    {
        $number = $this->number($key);
        if (!is_float($number)) {
            return $number;
        }
        $rounded = round($number);
        if ($rounded < PHP_INT_MIN || $rounded >= PHP_INT_MAX) {
            return null;
        }

        return (int) $rounded;
    }

    public function bool(string $key): ?bool
    {
        $value = $this->value($key);
        if (is_int($value) || is_string($value)) {
            return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        }

        return is_bool($value) ? $value : null;
    }

    /**
     * @return array<mixed>|null
     */
    public function array(string $key): ?array
    {
        $value = $this->value($key);

        return is_array($value) ? $value : null;
    }

    /**
     * @return list<non-empty-string>|null
     */
    public function strings(string $key): ?array
    {
        $items = $this->array($key);
        if (null === $items || !array_is_list($items)) {
            return null;
        }

        $strings = [];
        foreach ($items as $item) {
            $string = is_string($item) ? trim($item) : '';
            if ('' === $string) {
                return null;
            }
            $strings[] = $string;
        }

        return $strings;
    }

    /**
     * @return list<self>|null
     */
    public function inputs(string $key): ?array
    {
        $items = $this->array($key);
        if (null === $items || !array_is_list($items)) {
            return null;
        }

        $inputs = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                return null;
            }
            $inputs[] = self::from($item);
        }

        return $inputs;
    }

    public function input(string $key): ?self
    {
        $array = $this->array($key);

        return null === $array ? null : self::from($array);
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

    private function number(string $key): int|float|null
    {
        $value = $this->value($key);
        if (is_string($value) && is_numeric($value)) {
            $value += 0;
        }

        return is_int($value) || (is_float($value) && is_finite($value)) ? $value : null;
    }
}
