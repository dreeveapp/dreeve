<?php

declare(strict_types=1);

namespace App\Tests\Domain\Gear\Maintenance\UpdateGearMaintenanceComponent;

use App\Domain\Gear\Maintenance\UpdateGearMaintenanceComponent\UpdateGearMaintenanceComponent;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class UpdateGearMaintenanceComponentTest extends TestCase
{
    public function testFromPayload(): void
    {
        $command = UpdateGearMaintenanceComponent::fromPayload(Input::from([
            'gearComponentId' => '  gearComponent-chain  ',
            'label' => 'Updated chain',
            'installations' => [['parent' => 'gear:gear-b1']],
            'maintenanceTasks' => [
                ['id' => 'maintenanceTask-chain-lubed', 'label' => 'Lube', 'interval' => ['value' => 500, 'unit' => 'km']],
            ],
        ]));

        $this->assertSame('gearComponent-chain', (string) $command->getGearComponentId());
        $this->assertSame('Updated chain', (string) $command->getLabel());
        $this->assertCount(1, $command->getMaintenanceTasks());
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[TestWith([['label' => 'Updated chain', 'installations' => [['parent' => 'gear:gear-b1']], 'maintenanceTasks' => [['label' => 'Lube', 'interval' => ['value' => 500, 'unit' => 'km']]]]])]
    #[TestWith([['gearComponentId' => '   ', 'label' => 'Updated chain', 'installations' => [['parent' => 'gear:gear-b1']], 'maintenanceTasks' => [['label' => 'Lube', 'interval' => ['value' => 500, 'unit' => 'km']]]]])]
    public function testFromPayloadThrowsOnInvalidPayload(array $payload): void
    {
        $this->expectExceptionObject(CouldNotDeserializeCommand::invalidPayload('A "gearComponentId" is required.'));

        UpdateGearMaintenanceComponent::fromPayload(Input::from($payload));
    }
}
