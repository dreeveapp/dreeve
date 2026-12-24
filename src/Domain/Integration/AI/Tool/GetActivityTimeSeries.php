<?php

declare(strict_types=1);

namespace App\Domain\Integration\AI\Tool;

use App\Domain\Activity\ActivitySummaryRepository;
use App\Domain\Activity\Stream\ActivityStreamRepository;
use App\Domain\Activity\Stream\StreamType;
use App\Infrastructure\Exception\EntityNotFound;

final readonly class GetActivityTimeSeries implements AITool
{
    private const int INTERVAL_IN_SECONDS = 30;

    public function __construct(
        private ActivitySummaryRepository $activitySummaryRepository,
        private ActivityStreamRepository $activityStreamRepository,
    ) {
    }

    public function getName(): string
    {
        return 'get_activity_time_series';
    }

    public function getDescription(): string
    {
        return <<<DESC
            Retrieves how power, heart rate and cadence evolved over the course of a specific activity, using its unique activity ID.
            Use this tool when the user asks about change over time within an activity, for example how much the heart rate drifted during a set of intervals.
            It requires the activity ID as input and returns rows with the columns named in "columns", only for the streams that have data.
            Each row covers "intervalInSeconds" seconds and holds the averages of the values recorded in that time. This is not a workout interval, and efforts shorter than it are smoothed out.
            "offsetInSeconds" is the start of the row, counted from the start of the activity. Missing rows are gaps in the recording and a null value means nothing was recorded for that stream.
            Example requests include “Did my heart rate drift during the 3x20 minute intervals on activity 12345?” or “Did my power fade towards the end of activity 12345?”
            DESC;
    }

    public function getParameters(): array
    {
        return [
            ToolParameter::string('activityId', 'The id of the activity.', required: true),
        ];
    }

    public function __invoke(ToolArguments $arguments): array
    {
        $activityId = $arguments->getActivityId();

        try {
            $this->activitySummaryRepository->find($activityId);
        } catch (EntityNotFound) {
            throw new ToolFailed(sprintf('Activity "%s" does not exist.', $activityId));
        }

        $streams = $this->activityStreamRepository->findByActivityId($activityId);
        $time = $streams->filterOnType(StreamType::TIME)?->getData() ?? [];

        $columns = [];
        $slots = [];
        foreach ([StreamType::WATTS, StreamType::HEART_RATE, StreamType::CADENCE] as $streamType) {
            $data = $streams->filterOnType($streamType)?->getData() ?? [];
            foreach ($time as $index => $second) {
                $value = $data[$index] ?? null;
                if (null === $second || null === $value) {
                    continue;
                }
                if (StreamType::HEART_RATE === $streamType && 0 === (int) $value) {
                    continue;
                }

                $columns[$streamType->value] = $streamType->getApiKey();
                $slots[intdiv((int) $second, self::INTERVAL_IN_SECONDS)][$streamType->value][] = $value;
            }
        }
        ksort($slots);

        $rows = [];
        foreach ($slots as $slot => $values) {
            $row = [$slot * self::INTERVAL_IN_SECONDS];
            foreach (array_keys($columns) as $column) {
                $row[] = isset($values[$column]) ? (int) round(array_sum($values[$column]) / count($values[$column])) : null;
            }
            $rows[] = $row;
        }

        return [
            'intervalInSeconds' => self::INTERVAL_IN_SECONDS,
            'columns' => ['offsetInSeconds', ...array_values($columns)],
            'rows' => $rows,
        ];
    }
}
