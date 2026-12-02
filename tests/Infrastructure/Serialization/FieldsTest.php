<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Serialization;

use App\Infrastructure\Measurement\UnitSystem;
use App\Infrastructure\Serialization\Fields;
use App\Infrastructure\Serialization\InvalidField;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FieldsTest extends TestCase
{
    #[DataProvider('provideHas')]
    public function testHas(mixed $value, bool $expected): void
    {
        $this->assertSame($expected, Fields::strict(['key' => $value])->has('key'));
        $this->assertSame($expected, Fields::lenient(['key' => $value])->has('key'));
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function provideHas(): iterable
    {
        yield 'string' => ['value', true];
        yield 'zero' => [0, true];
        yield 'false' => [false, true];
        yield 'empty array' => [[], true];
        yield 'null' => [null, false];
        yield 'empty string' => ['', false];
        yield 'whitespace' => ["  \t\n", false];
    }

    public function testHasForAMissingKey(): void
    {
        $this->assertFalse(Fields::strict([])->has('key'));
        $this->assertFalse(Fields::lenient([])->has('key'));
    }

    #[DataProvider('provideString')]
    public function testString(mixed $value, ?string $expected): void
    {
        $this->assertSame($expected, Fields::strict(['key' => $value])->string('key'));
        $this->assertSame($expected, Fields::lenient(['key' => $value])->string('key'));
    }

    /**
     * @return iterable<string, array{mixed, ?string}>
     */
    public static function provideString(): iterable
    {
        yield 'string' => ['value', 'value'];
        yield 'trimmed' => ['  value  ', 'value'];
        yield 'zero string' => ['0', '0'];
        yield 'null' => [null, null];
        yield 'empty string' => ['', null];
        yield 'whitespace' => ['   ', null];
    }

    #[DataProvider('provideFloat')]
    public function testFloat(mixed $value, ?float $expected): void
    {
        $this->assertSame($expected, Fields::strict(['key' => $value])->float('key'));
        $this->assertSame($expected, Fields::lenient(['key' => $value])->float('key'));
    }

    /**
     * @return iterable<string, array{mixed, ?float}>
     */
    public static function provideFloat(): iterable
    {
        yield 'int' => [3, 3.0];
        yield 'float' => [3.7, 3.7];
        yield 'negative' => [-1.5, -1.5];
        yield 'numeric string' => ['3.7', 3.7];
        yield 'int string' => ['3', 3.0];
        yield 'padded string' => [' 3.7 ', 3.7];
        yield 'exponent string' => ['1e3', 1000.0];
        yield 'null' => [null, null];
        yield 'empty string' => ['', null];
        yield 'whitespace' => ['  ', null];
    }

    #[DataProvider('provideInt')]
    public function testInt(mixed $value, ?int $expected): void
    {
        $this->assertSame($expected, Fields::strict(['key' => $value])->int('key'));
        $this->assertSame($expected, Fields::lenient(['key' => $value])->int('key'));
    }

    /**
     * @return iterable<string, array{mixed, ?int}>
     */
    public static function provideInt(): iterable
    {
        yield 'int' => [3, 3];
        yield 'negative' => [-3, -3];
        yield 'whole float' => [3.0, 3];
        yield 'int string' => ['3', 3];
        yield 'whole float string' => ['3.0', 3];
        yield 'padded string' => [' 3 ', 3];
        yield 'max int' => [PHP_INT_MAX, PHP_INT_MAX];
        yield 'null' => [null, null];
        yield 'empty string' => ['', null];
    }

    #[DataProvider('provideRoundedInt')]
    public function testRoundedInt(mixed $value, ?int $expected): void
    {
        $this->assertSame($expected, Fields::strict(['key' => $value])->roundedInt('key'));
        $this->assertSame($expected, Fields::lenient(['key' => $value])->roundedInt('key'));
    }

    /**
     * @return iterable<string, array{mixed, ?int}>
     */
    public static function provideRoundedInt(): iterable
    {
        yield 'int' => [3, 3];
        yield 'rounded down' => [3.4, 3];
        yield 'rounded up' => [3.5, 4];
        yield 'negative' => [-3.5, -4];
        yield 'numeric string' => ['3.7', 4];
        yield 'null' => [null, null];
        yield 'empty string' => ['', null];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('provideFirstPresentKey')]
    public function testFirstPresentKeyWins(array $values, ?float $expectedFloat, ?int $expectedInt, ?int $expectedRoundedInt): void
    {
        foreach ([Fields::strict($values), Fields::lenient($values)] as $fields) {
            $this->assertSame($expectedFloat, $fields->float('enhanced_speed', 'speed'));
            $this->assertSame($expectedInt, $fields->int('enhanced_speed', 'speed'));
            $this->assertSame($expectedRoundedInt, $fields->roundedInt('enhanced_speed', 'speed'));
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, ?float, ?int, ?int}>
     */
    public static function provideFirstPresentKey(): iterable
    {
        yield 'first key' => [['enhanced_speed' => 4, 'speed' => 2], 4.0, 4, 4];
        yield 'missing first key' => [['speed' => 2], 2.0, 2, 2];
        yield 'empty first key' => [['enhanced_speed' => ' ', 'speed' => 2], 2.0, 2, 2];
        yield 'null first key' => [['enhanced_speed' => null, 'speed' => 2], 2.0, 2, 2];
        yield 'no key present' => [['other' => 2], null, null, null];
    }

    #[DataProvider('provideBool')]
    public function testBool(mixed $value, ?bool $expected): void
    {
        $this->assertSame($expected, Fields::strict(['key' => $value])->bool('key'));
        $this->assertSame($expected, Fields::lenient(['key' => $value])->bool('key'));
    }

    /**
     * @return iterable<string, array{mixed, ?bool}>
     */
    public static function provideBool(): iterable
    {
        yield 'true' => [true, true];
        yield 'false' => [false, false];
        yield 'int 1' => [1, true];
        yield 'int 0' => [0, false];
        yield 'string 1' => ['1', true];
        yield 'string 0' => ['0', false];
        yield 'string true' => ['true', true];
        yield 'string false' => ['false', false];
        yield 'string on' => ['on', true];
        yield 'string off' => ['off', false];
        yield 'string yes' => ['yes', true];
        yield 'string no' => ['no', false];
        yield 'uppercase padded' => [' TRUE ', true];
        yield 'null' => [null, null];
        yield 'empty string' => ['', null];
    }

    #[DataProvider('provideEnum')]
    public function testEnum(mixed $value, ?UnitSystem $expected): void
    {
        $this->assertSame($expected, Fields::strict(['key' => $value])->enum('key', UnitSystem::class));
        $this->assertSame($expected, Fields::lenient(['key' => $value])->enum('key', UnitSystem::class));
    }

    /**
     * @return iterable<string, array{mixed, ?UnitSystem}>
     */
    public static function provideEnum(): iterable
    {
        yield 'case' => ['metric', UnitSystem::METRIC];
        yield 'padded case' => [' imperial ', UnitSystem::IMPERIAL];
        yield 'null' => [null, null];
        yield 'empty string' => ['', null];
    }

    /**
     * @param ?list<string> $expected
     */
    #[DataProvider('provideStrings')]
    public function testStrings(mixed $value, ?array $expected): void
    {
        $this->assertSame($expected, Fields::strict(['key' => $value])->strings('key'));
        $this->assertSame($expected, Fields::lenient(['key' => $value])->strings('key'));
    }

    /**
     * @return iterable<string, array{mixed, ?list<string>}>
     */
    public static function provideStrings(): iterable
    {
        yield 'list' => [['a', 'b'], ['a', 'b']];
        yield 'trimmed without empties' => [[' a ', '', '  ', 'b'], ['a', 'b']];
        yield 'keyed' => [['x' => 'a', 'y' => 'b'], ['a', 'b']];
        yield 'empty list' => [[], []];
        yield 'null' => [null, null];
        yield 'empty string' => ['', null];
    }

    public function testFields(): void
    {
        $values = ['nested' => ['value' => ' 3 ']];

        $this->assertSame(3, Fields::strict($values)->fields('nested')?->int('value'));
        $this->assertSame(3, Fields::lenient($values)->fields('nested')?->int('value'));
        $this->assertNull(Fields::strict([])->fields('nested'));
        $this->assertNull(Fields::lenient(['nested' => null])->fields('nested'));
    }

    public function testFieldsList(): void
    {
        $values = ['items' => [['id' => 'a'], ['id' => ' b ']]];

        foreach ([Fields::strict($values), Fields::lenient($values)] as $fields) {
            $this->assertSame(
                ['a', 'b'],
                array_map(static fn (Fields $item): ?string => $item->string('id'), $fields->fieldsList('items') ?? []),
            );
        }
        $this->assertSame([], Fields::strict(['items' => []])->fieldsList('items'));
        $this->assertNull(Fields::strict([])->fieldsList('items'));
        $this->assertNull(Fields::lenient(['items' => ''])->fieldsList('items'));
    }

    /**
     * @param array<string, mixed>    $values
     * @param \Closure(Fields): mixed $read
     */
    #[DataProvider('provideInvalidInput')]
    public function testStrictThrowsOnInvalidInput(array $values, \Closure $read, string $expectedMessage): void
    {
        $this->expectExceptionObject(new InvalidField($expectedMessage));

        $read(Fields::strict($values));
    }

    /**
     * @param array<string, mixed>    $values
     * @param \Closure(Fields): mixed $read
     */
    #[DataProvider('provideInvalidInput')]
    public function testLenientReturnsNullOnInvalidInput(array $values, \Closure $read, string $expectedMessage): void
    {
        $this->assertNull($read(Fields::lenient($values)));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, \Closure(Fields): mixed, string}>
     */
    public static function provideInvalidInput(): iterable
    {
        yield 'string from int' => [['name' => 3], static fn (Fields $fields) => $fields->string('name'), '"name" must be a string.'];
        yield 'string from array' => [['name' => ['a']], static fn (Fields $fields) => $fields->string('name'), '"name" must be a string.'];
        yield 'float from text' => [['calories' => 'abc'], static fn (Fields $fields) => $fields->float('calories'), '"calories" must be a number.'];
        yield 'float from bool' => [['calories' => true], static fn (Fields $fields) => $fields->float('calories'), '"calories" must be a number.'];
        yield 'float from overflow' => [['calories' => '1e400'], static fn (Fields $fields) => $fields->float('calories'), '"calories" must be a number.'];
        yield 'float from NaN' => [['calories' => NAN], static fn (Fields $fields) => $fields->float('calories'), '"calories" must be a number.'];
        yield 'float from infinity' => [['calories' => INF], static fn (Fields $fields) => $fields->float('calories'), '"calories" must be a number.'];
        yield 'int from fraction' => [['width' => 3.7], static fn (Fields $fields) => $fields->int('width'), '"width" must be a whole number.'];
        yield 'int from fraction string' => [['width' => '3.7'], static fn (Fields $fields) => $fields->int('width'), '"width" must be a whole number.'];
        yield 'int from text' => [['width' => 'abc'], static fn (Fields $fields) => $fields->int('width'), '"width" must be a whole number.'];
        yield 'int from overflow' => [['width' => 1e20], static fn (Fields $fields) => $fields->int('width'), '"width" must be a whole number.'];
        yield 'rounded int from text' => [['heartRate' => 'abc'], static fn (Fields $fields) => $fields->roundedInt('heartRate'), '"heartRate" must be a number.'];
        yield 'rounded int from overflow' => [['heartRate' => 1e20], static fn (Fields $fields) => $fields->roundedInt('heartRate'), '"heartRate" must be a number.'];
        yield 'invalid first present key' => [['enhanced_speed' => 'abc', 'speed' => 2], static fn (Fields $fields) => $fields->float('enhanced_speed', 'speed'), '"enhanced_speed" must be a number.'];
        yield 'bool from text' => [['enabled' => 'banana'], static fn (Fields $fields) => $fields->bool('enabled'), '"enabled" must be a boolean.'];
        yield 'bool from int 2' => [['enabled' => 2], static fn (Fields $fields) => $fields->bool('enabled'), '"enabled" must be a boolean.'];
        yield 'bool from float' => [['enabled' => 1.0], static fn (Fields $fields) => $fields->bool('enabled'), '"enabled" must be a boolean.'];
        yield 'enum unknown case' => [['unit' => 'nautical'], static fn (Fields $fields) => $fields->enum('unit', UnitSystem::class), '"unit" must be one of "metric", "imperial".'];
        yield 'enum from int' => [['unit' => 1], static fn (Fields $fields) => $fields->enum('unit', UnitSystem::class), '"unit" must be one of "metric", "imperial".'];
        yield 'strings from string' => [['ids' => 'a'], static fn (Fields $fields) => $fields->strings('ids'), '"ids" must be a list of strings.'];
        yield 'strings with int item' => [['ids' => ['a', 3]], static fn (Fields $fields) => $fields->strings('ids'), '"ids" must be a list of strings.'];
        yield 'fields from string' => [['config' => 'a'], static fn (Fields $fields) => $fields->fields('config'), '"config" must be an object.'];
        yield 'nested field' => [['config' => ['width' => 'abc']], static fn (Fields $fields) => $fields->fields('config')?->int('width'), '"width" must be a whole number.'];
        yield 'fields list from string' => [['layout' => 'a'], static fn (Fields $fields) => $fields->fieldsList('layout'), '"layout" must be a list of objects.'];
        yield 'fields list with scalar item' => [['layout' => [['id' => 'a'], 'b']], static fn (Fields $fields) => $fields->fieldsList('layout'), '"layout" must be a list of objects.'];
        yield 'nested list field' => [['layout' => [['width' => 3.5]]], static fn (Fields $fields) => ($fields->fieldsList('layout')[0] ?? null)?->int('width'), '"width" must be a whole number.'];
    }
}
