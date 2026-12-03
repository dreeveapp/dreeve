<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Domain\Integration\Notification\Shoutrrr\ConfiguredNotificationUrls;
use App\Infrastructure\Serialization\Input;

final readonly class NotificationSettings
{
    private function __construct(
        private ConfiguredNotificationUrls $configuredNotificationUrls,
        private bool $notifyOnSuccessfulImport,
    ) {
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public static function fromArray(?array $data): self
    {
        $notifications = Input::from($data ?? [])->input('notifications') ?? Input::from([]);
        $services = array_values(array_filter(
            $notifications->array('services') ?? [],
            static fn (mixed $service): bool => is_string($service) && '' !== trim($service)
        ));

        return new self(
            configuredNotificationUrls: ConfiguredNotificationUrls::fromConfig($services),
            notifyOnSuccessfulImport: $notifications->bool('notifyOnSuccessfulBuild') ?? true,
        );
    }

    public function getConfiguredNotificationUrls(): ConfiguredNotificationUrls
    {
        return $this->configuredNotificationUrls;
    }

    public function shouldNotifyOnSuccessfulImport(): bool
    {
        return $this->notifyOnSuccessfulImport;
    }
}
