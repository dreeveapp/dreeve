<?php

namespace App\Infrastructure\Twig;

use Twig\Attribute\AsTwigFilter;

use function Symfony\Component\String\u;

final readonly class StringTwigExtension
{
    #[AsTwigFilter('ellipses')]
    public static function doEllipses(string $string, int $maxLength): string
    {
        return u($string)->truncate($maxLength, '...')->toString();
    }

    #[AsTwigFilter('repeat')]
    public static function doRepeat(string $char, int $times): string
    {
        return str_repeat($char, $times);
    }

    #[AsTwigFilter('countUppercaseChars')]
    public static function doCountUpperCaseChars(string $string): int
    {
        /** @var string $stringWithoutUppercaseChars */
        $stringWithoutUppercaseChars = preg_replace('/[A-Z]/', '', $string);

        return strlen($string) - strlen($stringWithoutUppercaseChars);
    }
}
