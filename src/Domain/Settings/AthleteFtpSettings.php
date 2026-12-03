<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Domain\Ftp\FtpHistory;
use App\Infrastructure\Serialization\Input;

final readonly class AthleteFtpSettings
{
    private function __construct(
        private FtpHistory $ftpHistory,
    ) {
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public static function fromArray(?array $data): self
    {
        return new self(FtpHistory::fromArray(Input::from($data ?? [])->array('ftpHistory') ?? []));
    }

    public function getHistory(): FtpHistory
    {
        return $this->ftpHistory;
    }
}
