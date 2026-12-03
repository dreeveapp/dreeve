<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Serialization;

use App\Infrastructure\Serialization\Input;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InputTest extends TestCase
{
    #[DataProvider('provideHas')]
    public function testHas(mixed $value, bool $expected): void
    {
        $this->assertSame($expected, Input::from(['key' => $value])->has('key'));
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

    #[DataProvider('provideString')]
    public function testString(mixed $value, ?string $expected): void
    {
        $this->assertSame($expected, Input::from(['key' => $value])->string('key'));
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
        yield 'int' => [3, null];
        yield 'array' => [['a'], null];
    }

    #[DataProvider('provideFloat')]
    public function testFloat(mixed $value, ?float $expected): void
    {
        $this->assertSame($expected, Input::from(['key' => $value])->float('key'));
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
        yield 'padded string' => [' 3.7 ', 3.7];
        yield 'exponent string' => ['1e3', 1000.0];
        yield 'null' => [null, null];
        yield 'empty string' => ['', null];
        yield 'text' => ['abc', null];
        yield 'bool' => [true, null];
        yield 'overflow' => ['1e400', null];
        yield 'NaN' => [NAN, null];
        yield 'infinity' => [INF, null];
    }

    #[DataProvider('provideInt')]
    public function testInt(mixed $value, ?int $expected): void
    {
        $this->assertSame($expected, Input::from(['key' => $value])->int('key'));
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
        yield 'fraction' => [3.7, null];
        yield 'fraction string' => ['3.7', null];
        yield 'text' => ['abc', null];
        yield 'overflow' => [1e20, null];
    }

    #[DataProvider('provideRoundedInt')]
    public function testRoundedInt(mixed $value, ?int $expected): void
    {
        $this->assertSame($expected, Input::from(['key' => $value])->roundedInt('key'));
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
        yield 'text' => ['abc', null];
        yield 'overflow' => [1e20, null];
    }

    /**
     * @param ?array<mixed> $expected
     */
    #[DataProvider('provideArray')]
    public function testArray(mixed $value, ?array $expected): void
    {
        $this->assertSame($expected, Input::from(['key' => $value])->array('key'));
    }

    /**
     * @return iterable<string, array{mixed, ?array<mixed>}>
     */
    public static function provideArray(): iterable
    {
        yield 'array' => [['a' => ' 1 '], ['a' => ' 1 ']];
        yield 'empty array' => [[], []];
        yield 'null' => [null, null];
        yield 'string' => ['a', null];
        yield 'int' => [3, null];
    }

    /**
     * @param ?list<string> $expected
     */
    #[DataProvider('provideStrings')]
    public function testStrings(mixed $value, ?array $expected): void
    {
        $this->assertSame($expected, Input::from(['key' => $value])->strings('key'));
    }

    /**
     * @return iterable<string, array{mixed, ?list<string>}>
     */
    public static function provideStrings(): iterable
    {
        yield 'list' => [['a', ' b '], ['a', 'b']];
        yield 'empty list' => [[], []];
        yield 'null' => [null, null];
        yield 'string' => ['a', null];
        yield 'keyed' => [['k' => 'a'], null];
        yield 'non-string item' => [['a', 1], null];
        yield 'blank item' => [['a', ' '], null];
    }

    /**
     * @param ?list<Input> $expected
     */
    #[DataProvider('provideInputs')]
    public function testInputs(mixed $value, ?array $expected): void
    {
        $this->assertEquals($expected, Input::from(['key' => $value])->inputs('key'));
    }

    /**
     * @return iterable<string, array{mixed, ?list<Input>}>
     */
    public static function provideInputs(): iterable
    {
        yield 'list' => [[['a' => 1], []], [Input::from(['a' => 1]), Input::from([])]];
        yield 'empty list' => [[], []];
        yield 'null' => [null, null];
        yield 'string' => ['a', null];
        yield 'keyed' => [['k' => ['a' => 1]], null];
        yield 'non-array item' => [[['a' => 1], 'b'], null];
    }

    #[DataProvider('provideInput')]
    public function testInput(mixed $value, ?Input $expected): void
    {
        $this->assertEquals($expected, Input::from(['key' => $value])->input('key'));
    }

    /**
     * @return iterable<string, array{mixed, ?Input}>
     */
    public static function provideInput(): iterable
    {
        yield 'array' => [['a' => 1], Input::from(['a' => 1])];
        yield 'empty array' => [[], Input::from([])];
        yield 'null' => [null, null];
        yield 'string' => ['a', null];
    }

    #[DataProvider('provideBool')]
    public function testBool(mixed $value, ?bool $expected): void
    {
        $this->assertSame($expected, Input::from(['key' => $value])->bool('key'));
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
        yield 'text' => ['banana', null];
        yield 'int 2' => [2, null];
        yield 'float' => [1.0, null];
    }
}
