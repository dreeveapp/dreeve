<?php

declare(strict_types=1);

namespace App\Domain\Strava\Webhook;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
final readonly class WebhookEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        #[ORM\Id, ORM\Column(type: Types::STRING, unique: true)]
        private string $objectId,
        #[ORM\Column(type: Types::STRING)]
        private string $objectType,
        #[ORM\Column(type: Types::STRING)]
        private WebhookAspectType $aspectType,
        #[ORM\Column(type: Types::JSON)]
        private array $payload,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function create(
        string $objectId,
        string $objectType,
        WebhookAspectType $aspectType,
        array $payload,
    ): self {
        return new self(
            objectId: $objectId,
            objectType: $objectType,
            aspectType: $aspectType,
            payload: $payload,
        );
    }

    public function getObjectId(): string
    {
        return $this->objectId;
    }

    public function getObjectType(): string
    {
        return $this->objectType;
    }

    public function getAspectType(): WebhookAspectType
    {
        return $this->aspectType;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }
}
