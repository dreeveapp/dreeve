<?php

declare(strict_types=1);

namespace App\Application\PageMetadata;

use App\Infrastructure\ValueObject\String\KernelProjectDir;

final readonly class OpenGraphImageCanvas
{
    public const int WIDTH = 1200;
    public const int HEIGHT = 630;
    private const int PADDING = 72;
    private const int AVATAR_SIZE = 112;

    public function __construct(
        private KernelProjectDir $kernelProjectDir,
    ) {
    }

    public function draw(OpenGraphCard $card): string
    {
        $palette = $card->getTheme()->palette();
        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagefill($image, 0, 0, $this->color($image, $palette->getBackground()));
        imagefilledrectangle($image, 0, self::HEIGHT - 16, self::WIDTH, self::HEIGHT, $this->color($image, '#FC5200'));

        $athleteX = self::PADDING;
        if (($avatar = $this->avatar($card->getProfilePicture())) instanceof \GdImage) {
            imagecopy($image, $avatar, self::PADDING, self::PADDING, 0, 0, self::AVATAR_SIZE, self::AVATAR_SIZE);
            $athleteX += self::AVATAR_SIZE + 28;
        }
        imagettftext($image, 30, 0, $athleteX, self::PADDING + 70, $this->color($image, $palette->getText()), $this->font('Bold'), $this->withoutEmoji($card->getAthleteName()));

        $logo = imagecreatefrompng($this->kernelProjectDir.'/public/assets/images/manifest/icon-512.png') ?: throw new \RuntimeException('Could not load the Dreeve logo');
        imagecopyresampled($image, $logo, self::WIDTH - self::PADDING - self::AVATAR_SIZE, self::PADDING, 0, 0, self::AVATAR_SIZE, self::AVATAR_SIZE, imagesx($logo), imagesy($logo));

        $this->drawText($image, $card->getSubtitle(), 24, 262, 'Regular', $palette->getMuted());
        $this->drawText($image, $card->getTitle(), 48, 336, 'Bold', $palette->getText(), 2, 70);

        $stats = $card->getStats();
        $columnWidth = intdiv(self::WIDTH - 2 * self::PADDING, count($stats));
        foreach (array_keys($stats) as $i => $label) {
            $x = self::PADDING + $i * $columnWidth;
            imagettftext($image, 18, 0, $x, 486, $this->color($image, $palette->getMuted()), $this->font('Regular'), mb_strtoupper((string) $label));
            imagettftext($image, $card->getStatsValueSize(), 0, $x, $card->getStatsValueY(), $this->color($image, $palette->getText()), $this->font('Bold'), $stats[$label]);
        }

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function drawText(\GdImage $image, string $text, int $size, int $y, string $weight, string $color, int $maxLines = 1, int $lineHeight = 0): void
    {
        foreach ($this->wrap($this->withoutEmoji($text), $size, $this->font($weight), $maxLines) as $i => $line) {
            imagettftext($image, $size, 0, self::PADDING, $y + $i * $lineHeight, $this->color($image, $color), $this->font($weight), $line);
        }
    }

    private function avatar(?string $profilePicture): ?\GdImage
    {
        if (null === $profilePicture || false === getimagesizefromstring($profilePicture) || !$source = imagecreatefromstring($profilePicture)) {
            return null;
        }

        $sourceSize = min(imagesx($source), imagesy($source));
        $avatar = imagecreatetruecolor(self::AVATAR_SIZE, self::AVATAR_SIZE);
        imagealphablending($avatar, false);
        imagesavealpha($avatar, true);
        imagecopyresampled(
            dst_image: $avatar,
            src_image: $source,
            dst_x: 0,
            dst_y: 0,
            src_x: intdiv(imagesx($source) - $sourceSize, 2),
            src_y: intdiv(imagesy($source) - $sourceSize, 2),
            dst_width: self::AVATAR_SIZE,
            dst_height: self::AVATAR_SIZE,
            src_width: $sourceSize,
            src_height: $sourceSize,
        );

        $radius = self::AVATAR_SIZE / 2;
        for ($x = 0; $x < self::AVATAR_SIZE; ++$x) {
            for ($y = 0; $y < self::AVATAR_SIZE; ++$y) {
                $coverage = clamp($radius - hypot($x + 0.5 - $radius, $y + 0.5 - $radius), 0.0, 1.0);
                if ($coverage >= 1.0) {
                    continue;
                }
                $rgb = imagecolorat($avatar, $x, $y);
                imagesetpixel($avatar, $x, $y, (int) imagecolorallocatealpha(
                    image: $avatar,
                    red: ($rgb >> 16) & 0xFF,
                    green: ($rgb >> 8) & 0xFF,
                    blue: $rgb & 0xFF,
                    alpha: clamp((int) round(127 * (1 - $coverage)), 0, 127),
                ));
            }
        }

        return $avatar;
    }

    /**
     * @return list<string>
     */
    private function wrap(string $text, int $size, string $font, int $maxLines): array
    {
        $maxWidth = self::WIDTH - 2 * self::PADDING;
        $lines = [''];
        foreach (preg_split('/\s+/', trim($text)) ?: [] as $word) {
            $last = array_key_last($lines);
            $candidate = ltrim($lines[$last].' '.$word);
            if ('' === $lines[$last] || $this->textWidth($candidate, $size, $font) <= $maxWidth) {
                $lines[$last] = $candidate;
                continue;
            }
            $lines[] = $word;
        }

        $isCut = count($lines) > $maxLines;
        $lines = array_slice($lines, 0, $maxLines);

        return array_map(function (string $line, int $i) use ($isCut, $maxLines, $maxWidth, $size, $font): string {
            if ($this->textWidth($line, $size, $font) <= $maxWidth && (!$isCut || $i !== $maxLines - 1)) {
                return $line;
            }
            while ('' !== $line && $this->textWidth($line.'…', $size, $font) > $maxWidth) {
                $line = mb_substr($line, 0, -1);
            }

            return rtrim($line).'…';
        }, $lines, array_keys($lines));
    }

    private function textWidth(string $text, int $size, string $font): int
    {
        $box = imagettfbbox($size, 0, $font, $text);

        return $box ? $box[2] - $box[0] : 0;
    }

    private function withoutEmoji(string $text): string
    {
        return trim((string) preg_replace('/[\p{So}\x{FE0F}\x{200D}\x{10000}-\x{10FFFF}]/u', '', $text));
    }

    private function font(string $weight): string
    {
        return $this->kernelProjectDir.'/resources/fonts/Inter-'.$weight.'.ttf';
    }

    private function color(\GdImage $image, string $hex): int
    {
        $rgb = (int) hexdec(ltrim($hex, '#'));

        return (int) imagecolorallocate($image, ($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
    }
}
