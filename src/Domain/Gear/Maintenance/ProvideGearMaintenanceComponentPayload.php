<?php

declare(strict_types=1);

namespace App\Domain\Gear\Maintenance;

use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\SportType\SportTypes;
use App\Domain\Gear\Maintenance\Installation\GearComponentInstallation;
use App\Domain\Gear\Maintenance\Installation\GearComponentInstallations;
use App\Domain\Gear\Maintenance\Installation\InstallationParent;
use App\Domain\Gear\Maintenance\Task\IntervalUnit;
use App\Domain\Gear\Maintenance\Task\MaintenanceTask;
use App\Domain\Gear\Maintenance\Task\MaintenanceTaskId;
use App\Domain\Gear\Maintenance\Task\MaintenanceTasks;
use App\Infrastructure\CQRS\Command\Deserialize\CouldNotDeserializeCommand;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\String\Name;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

trait ProvideGearMaintenanceComponentPayload
{
    private static function parseInstallations(Input $input): GearComponentInstallations
    {
        if (!$input->has('installations')) {
            return GearComponentInstallations::empty();
        }

        $installations = GearComponentInstallations::empty();
        foreach ($input->array('installations') ?? throw CouldNotDeserializeCommand::invalidPayload('"installations" must be an array.') as $item) {
            $installation = is_array($item) ? Input::from($item) : throw CouldNotDeserializeCommand::invalidPayload('Each installation must be an object.');
            $parentReference = $installation->string('parent') ?? throw CouldNotDeserializeCommand::invalidPayload('A non-empty "parent" is required for each installation.');
            try {
                $parent = InstallationParent::fromString($parentReference);
            } catch (\InvalidArgumentException) {
                throw CouldNotDeserializeCommand::invalidPayload(sprintf('Invalid installation parent "%s".', $parentReference));
            }

            $from = self::parseInstallationDate(
                installation: $installation,
                key: 'from',
            );
            $until = self::parseInstallationDate(
                installation: $installation,
                key: 'until',
            );
            if ($from instanceof SerializableDateTime && $until instanceof SerializableDateTime && $until->isBeforeOrOn($from)) {
                throw CouldNotDeserializeCommand::invalidPayload('The "until" date of an installation must be after its "from" date.');
            }

            $sportTypes = $installation->array('sportTypes');
            if (null === $sportTypes && $installation->has('sportTypes')) {
                throw CouldNotDeserializeCommand::invalidPayload('The "sportTypes" of an installation must be an array.');
            }

            $installations->add(GearComponentInstallation::create(
                parent: $parent,
                from: $from,
                until: $until,
                sportTypes: SportTypes::fromArray(array_map(
                    static function (mixed $sportType): SportType {
                        if (!is_string($sportType) || !($parsed = SportType::tryFrom($sportType))) {
                            throw CouldNotDeserializeCommand::invalidPayload(sprintf('Invalid sport type "%s".', is_scalar($sportType) ? $sportType : gettype($sportType)));
                        }

                        return $parsed;
                    },
                    array_values($sportTypes ?? []),
                )),
            ));
        }

        return $installations;
    }

    private static function parseInstallationDate(Input $installation, string $key): ?SerializableDateTime
    {
        if (!$installation->has($key)) {
            return null;
        }
        $date = $installation->string($key);
        if (null === $date || !($parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date)) || $parsed->format('Y-m-d') !== $date) {
            throw CouldNotDeserializeCommand::invalidPayload(sprintf('Each installation "%s" date must be formatted as YYYY-MM-DD.', $key));
        }

        return SerializableDateTime::fromDateTimeImmutable($parsed);
    }

    private static function parseMaintenanceTasks(Input $input, bool $generateMissingIds): MaintenanceTasks
    {
        if (!$input->has('maintenanceTasks')) {
            return MaintenanceTasks::empty();
        }

        $maintenanceTasks = MaintenanceTasks::empty();
        foreach ($input->array('maintenanceTasks') ?? throw CouldNotDeserializeCommand::invalidPayload('"maintenanceTasks" must be an array.') as $item) {
            $task = is_array($item) ? Input::from($item) : throw CouldNotDeserializeCommand::invalidPayload('Each maintenance task must be an object.');
            $interval = $task->input('interval');
            $intervalValue = $interval?->int('value');
            $intervalUnitValue = $interval?->string('unit');
            if (null === $intervalValue || null === $intervalUnitValue) {
                throw CouldNotDeserializeCommand::invalidPayload('Each maintenance task requires an "interval" with "value" and "unit".');
            }

            $taskId = $task->string('id');
            if (null === $taskId && !$generateMissingIds) {
                throw CouldNotDeserializeCommand::invalidPayload('An "id" is required for each maintenance task.');
            }

            $maintenanceTasks->add(MaintenanceTask::create(
                id: null !== $taskId ? MaintenanceTaskId::fromString($taskId) : MaintenanceTaskId::random(),
                label: Name::fromString($task->string('label') ?? throw CouldNotDeserializeCommand::invalidPayload('A non-empty "label" is required for each maintenance task.')),
                intervalValue: $intervalValue,
                intervalUnit: IntervalUnit::tryFrom($intervalUnitValue) ?? throw CouldNotDeserializeCommand::invalidPayload(sprintf('Invalid interval unit "%s".', $intervalUnitValue)),
            ));
        }

        $ids = $maintenanceTasks->map(static fn (MaintenanceTask $task): string => (string) $task->getId());
        if (count($ids) !== count(array_unique($ids))) {
            throw CouldNotDeserializeCommand::invalidPayload('Duplicate maintenance task ids found.');
        }

        return $maintenanceTasks;
    }
}
