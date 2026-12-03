<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Infrastructure\Serialization\Input;

final readonly class SecuritySettings
{
    private function __construct(
        private bool $requiresAuthentication,
        private bool $visitorsCanDownloadOriginalFiles,
    ) {
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public static function fromArray(?array $data): self
    {
        $input = Input::from($data ?? []);

        return new self(
            requiresAuthentication: $input->bool('requiresAuthentication') ?? false,
            visitorsCanDownloadOriginalFiles: $input->bool('visitorsCanDownloadOriginalFiles') ?? false,
        );
    }

    public function requiresAuthentication(): bool
    {
        return $this->requiresAuthentication;
    }

    public function visitorsCanDownloadOriginalFiles(): bool
    {
        return $this->visitorsCanDownloadOriginalFiles;
    }
}
