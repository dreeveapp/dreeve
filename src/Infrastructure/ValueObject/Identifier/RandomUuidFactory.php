<?php

declare(strict_types=1);

namespace App\Infrastructure\ValueObject\Identifier;

use Symfony\Component\Uid\Uuid;

class RandomUuidFactory implements UuidFactory
{
    public function random(): string
    {
        return Uuid::v4()->toRfc4122();
    }
}
