<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\Widget\TrainingGoals;

use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\SportType\SportTypes;
use App\Domain\Dashboard\InvalidDashboardLayout;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\ValueObject\Collection;
use App\Infrastructure\ValueObject\Time\DateRange;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;

/**
 * @extends Collection<TrainingGoal>
 */
final class TrainingGoals extends Collection
{
    public function getItemClassName(): string
    {
        return TrainingGoal::class;
    }

    public static function fromConfig(Input $config): self
    {
        $goals = $config->array('goals') ?? [];
        if ([] === $goals) {
            return self::empty();
        }

        $trainingGoals = [];

        foreach (array_keys($goals) as $trainingGoalPeriod) {
            if (TrainingGoalPeriod::tryFrom((string) $trainingGoalPeriod)) {
                continue;
            }

            throw new InvalidDashboardLayout(sprintf('"%s" is not a valid goal period', $trainingGoalPeriod));
        }

        $goalsConfig = Input::from($goals);
        foreach (array_keys($goals) as $period) {
            $trainingGoalPeriod = TrainingGoalPeriod::from((string) $period);
            foreach ($goalsConfig->inputs($trainingGoalPeriod->value) ?? throw new InvalidDashboardLayout('Invalid TrainingGoals configuration provided') as $goalConfig) {
                foreach (['label', 'type', 'goal', 'sportTypesToInclude'] as $requiredKey) {
                    if ($goalConfig->has($requiredKey)) {
                        continue;
                    }
                    throw new InvalidDashboardLayout(sprintf('"%s" property is required', $requiredKey));
                }

                $label = $goalConfig->string('label') ?? throw new InvalidDashboardLayout('"label" property cannot be empty');
                $goal = $goalConfig->float('goal') ?? throw new InvalidDashboardLayout('"goal" property must be a valid number');

                $typeValue = $goalConfig->string('type') ?? '';
                $type = TrainingGoalType::tryFrom($typeValue) ?? throw new InvalidDashboardLayout(sprintf('"%s" is not a valid goalType', $typeValue));

                $unit = in_array($type, TrainingGoalType::simpleUnitRelated(), true)
                    ? TrainingGoal::SIMPLE
                    : $goalConfig->string('unit') ?? throw new InvalidDashboardLayout(sprintf('"unit" property is required for goal type "%s"', $type->value));

                $sportTypesToIncludeConfig = $goalConfig->strings('sportTypesToInclude') ?? throw new InvalidDashboardLayout('"sportTypesToInclude" property must be an array');
                if ([] === $sportTypesToIncludeConfig) {
                    throw new InvalidDashboardLayout('"sportTypesToInclude" property cannot be empty');
                }

                $sportTypesToInclude = SportTypes::empty();
                foreach ($sportTypesToIncludeConfig as $sportTypeToInclude) {
                    if (!$sportType = SportType::tryFrom($sportTypeToInclude)) {
                        throw new InvalidDashboardLayout(sprintf('"%s" is not a valid sport type', $sportTypeToInclude));
                    }
                    $sportTypesToInclude->add($sportType);
                }

                if (in_array($type, TrainingGoalType::lengthRelated(), true) && !in_array($unit, [
                    TrainingGoal::KILOMETER,
                    TrainingGoal::METER,
                    TrainingGoal::MILES,
                    TrainingGoal::FOOT,
                ], true)) {
                    throw new InvalidDashboardLayout(sprintf('The unit "%s" is not valid for goal type "%s"', $unit, $type->value));
                }

                if (TrainingGoalType::MOVING_TIME === $type && !in_array($unit, [
                    TrainingGoal::HOUR,
                    TrainingGoal::MINUTE,
                ], true)) {
                    throw new InvalidDashboardLayout(sprintf('The unit "%s" is not valid for goal type "%s"', $unit, $type->value));
                }

                $restrictToDateRange = null;
                $dateRangeConfig = $goalConfig->input('restrictToDateRange');
                $from = $dateRangeConfig?->string('from');
                $to = $dateRangeConfig?->string('to');
                if (null !== $from || null !== $to) {
                    if (null === $from || null === $to) {
                        throw new InvalidDashboardLayout('"restrictToDateRange" requires both "from" and "to" keys');
                    }
                    try {
                        $restrictToDateRange = DateRange::fromDates(
                            from: SerializableDateTime::fromString($from),
                            till: SerializableDateTime::fromString($to.' 23:59:59'),
                        );
                    } catch (\DateMalformedStringException) {
                        throw new InvalidDashboardLayout('"restrictToDateRange" contains invalid date values, expected format "YYYY-MM-DD"');
                    } catch (\InvalidArgumentException) {
                        throw new InvalidDashboardLayout('"restrictToDateRange.from" must be before or equal to "restrictToDateRange.to"');
                    }
                }

                $trainingGoals[] = TrainingGoal::create(
                    label: $label,
                    type: $type,
                    period: $trainingGoalPeriod,
                    goal: $goal,
                    unit: $unit,
                    sportTypesToInclude: $sportTypesToInclude,
                    restrictToDateRange: $restrictToDateRange,
                );
            }
        }

        return self::fromArray($trainingGoals);
    }
}
