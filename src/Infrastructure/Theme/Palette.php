<?php

declare(strict_types=1);

namespace App\Infrastructure\Theme;

final readonly class Palette
{
    public function __construct(
        private string $background,
        private string $band,
        private string $border,
        private string $text,
        private string $muted,
        private string $faint,
        private string $divider,
    ) {
    }

    public function getBackground(): string
    {
        return $this->background;
    }

    public function getBand(): string
    {
        return $this->band;
    }

    public function getBorder(): string
    {
        return $this->border;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function getMuted(): string
    {
        return $this->muted;
    }

    public function getFaint(): string
    {
        return $this->faint;
    }

    public function getDivider(): string
    {
        return $this->divider;
    }
}
