<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
final readonly class Setting
{
    private function __construct(
        #[ORM\Id, ORM\Column(type: Types::STRING)]
        public string $name,
        #[ORM\Column(type: Types::TEXT)]
        public string $value,
    ) {
    }
}
