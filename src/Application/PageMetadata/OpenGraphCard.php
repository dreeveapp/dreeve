<?php

declare(strict_types=1);

namespace App\Application\PageMetadata;

use App\Infrastructure\Theme\ImageTheme;

final readonly class OpenGraphCard
{
    /**
     * @param array<string, string> $stats
     */
    public function __construct(
        private ImageTheme $theme,
        private string $athleteName,
        private ?string $profilePicture,
        private string $subtitle,
        private string $title,
        private array $stats,
        private int $statsValueY,
        private int $statsValueSize,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            theme: ImageTheme::from($data['theme']),
            athleteName: $data['athleteName'],
            profilePicture: null === $data['profilePicture'] ? null : (base64_decode((string) $data['profilePicture'], true) ?: null),
            subtitle: $data['subtitle'],
            title: $data['title'],
            stats: $data['stats'],
            statsValueY: $data['statsValueY'],
            statsValueSize: $data['statsValueSize'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'theme' => $this->theme->value,
            'athleteName' => $this->athleteName,
            'profilePicture' => null === $this->profilePicture ? null : base64_encode($this->profilePicture),
            'subtitle' => $this->subtitle,
            'title' => $this->title,
            'stats' => $this->stats,
            'statsValueY' => $this->statsValueY,
            'statsValueSize' => $this->statsValueSize,
        ];
    }

    public function getTheme(): ImageTheme
    {
        return $this->theme;
    }

    public function getAthleteName(): string
    {
        return $this->athleteName;
    }

    public function getProfilePicture(): ?string
    {
        return $this->profilePicture;
    }

    public function getSubtitle(): string
    {
        return $this->subtitle;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * @return array<string, string>
     */
    public function getStats(): array
    {
        return $this->stats;
    }

    public function getStatsValueY(): int
    {
        return $this->statsValueY;
    }

    public function getStatsValueSize(): int
    {
        return $this->statsValueSize;
    }
}
