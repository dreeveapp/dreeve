<?php

declare(strict_types=1);

namespace App\Domain\Import\FileParser;

use App\Domain\Activity\Activity;
use App\Domain\Activity\ActivityIdFactory;
use App\Domain\Activity\ActivityName;
use App\Domain\Activity\ImportSource;
use App\Domain\Activity\Lap\ActivityLap;
use App\Domain\Activity\Math;
use App\Domain\Activity\Route\RouteGeography;
use App\Domain\Activity\Shifting\ActivityDrivetrainUsages;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\Stream\StreamType;
use App\Domain\Activity\WorldType;
use App\Domain\Import\SupportedFileExtension;
use App\Domain\Media\MediaItemIds;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Measurement\Velocity\MetersPerSecond;
use App\Infrastructure\ValueObject\String\ExternalReferenceId;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use App\Infrastructure\ValueObject\Time\SerializableTimezone;

final readonly class TcxFileParser implements ActivityFileParser
{
    public function __construct(
        private ActivityIdFactory $activityIdFactory,
        private ActivityLapsMapper $activityLapsMapper,
        private ActivityStreamsMapper $activityStreamsMapper,
        private ?SerializableTimezone $timezone,
    ) {
    }

    public function supportedExtension(): SupportedFileExtension
    {
        return SupportedFileExtension::TCX;
    }

    public function parse(RawActivityFile $file): ParsedActivityFile
    {
        $contents = $file->getContents();
        if ('' === trim($contents)) {
            throw new CouldNotParseActivityFile(message: sprintf('Could not read "%s"', $file->getPath()->getFilename()), activityFile: $file);
        }

        $xml = Xml::load($contents);
        if (!$xml instanceof \SimpleXMLElement) {
            throw new CouldNotParseActivityFile(message: sprintf('"%s" is not valid TCX XML', $file->getPath()->getFilename()), activityFile: $file);
        }

        $activityXml = $xml->Activities->Activity ?? null;
        if (null === $activityXml) {
            throw new CouldNotParseActivityFile(message: sprintf('No <Activity> found in "%s"', $file->getPath()->getFilename()), activityFile: $file);
        }

        $sportType = SportTypeName::fromString((string) $activityXml['Sport'])->toSportType() ?? SportType::WORKOUT;
        $deviceName = $this->stringChild($activityXml->Creator, 'Name');
        $notes = trim($this->stringChild($activityXml, 'Notes') ?? '');

        [$laps, $streams, $startTimestamp] = $this->parseLapsAndStreams($activityXml);

        if (null === $startTimestamp) {
            throw new CouldNotParseActivityFile(message: sprintf('No trackpoints with a timestamp found in "%s"', $file->getPath()->getFilename()), activityFile: $file);
        }

        $velocities = array_filter($streams[StreamType::VELOCITY->value], static fn (mixed $v): bool => null !== $v);
        if ([] === $velocities) {
            // Files without per-trackpoint TPX/Speed (e.g. Polar exports) still carry
            // cumulative distance + time per trackpoint; derive velocity from those.
            $streams[StreamType::VELOCITY->value] = StreamMath::deriveVelocityStream(
                $streams[StreamType::DISTANCE->value],
                $streams[StreamType::TIME->value],
            );
            $velocities = array_filter($streams[StreamType::VELOCITY->value], static fn (mixed $v): bool => null !== $v);
        }
        if ([] === $velocities
            && [] === array_filter($streams[StreamType::DISTANCE->value], static fn (mixed $v): bool => null !== $v)
            && [] !== array_filter($streams[StreamType::LAT_LNG->value], is_array(...))) {
            // Huawei Health exports carry neither speed nor distance per trackpoint;
            // reconstruct the distance from the GPS track, like the GPX parser does.
            $streams[StreamType::DISTANCE->value] = StreamMath::deriveDistanceStream($streams[StreamType::LAT_LNG->value]);
            $streams[StreamType::VELOCITY->value] = StreamMath::deriveVelocityStream(
                $streams[StreamType::DISTANCE->value],
                $streams[StreamType::TIME->value],
            );
        }

        $activityId = $this->activityIdFactory->random();
        $startDateTime = SerializableDateTime::fromTimestamp($startTimestamp)->toTimezone($this->timezone ?? SerializableTimezone::UTC());
        $activityLaps = $this->activityLapsMapper->map($laps, $activityId);
        $activity = Activity::create(
            activityId: $activityId,
            startDateTime: $startDateTime,
            sportType: $sportType,
            worldType: WorldType::fromDeviceAndActivityName(
                deviceName: $deviceName,
                activityName: $file->getPath()->getFilename()
            ),
            importSource: ImportSource::TCX_FILE,
            externalReferenceId: ExternalReferenceId::fromString($file->getPath()->getFilename()),
            name: ActivityName::from($startDateTime, $sportType),
            description: '' !== $notes ? $notes : null,
            distance: Kilometer::from(round($activityLaps->sum(static fn (ActivityLap $lap): float => $lap->getDistance()->toFloat()) / 1000, 3)),
            elevation: Meter::from(round($activityLaps->sum(static fn (ActivityLap $lap): float => $lap->getElevationDifference()->toFloat()))),
            descent: Meter::from(round(StreamMath::descent($streams[StreamType::ALTITUDE->value]))),
            startingCoordinate: StreamMath::firstCoordinate($streams),
            calories: $this->sumCalories($activityXml),
            kilojoules: null,
            averagePower: Math::average($streams[StreamType::WATTS->value]),
            maxPower: Math::max($streams[StreamType::WATTS->value]),
            averageSpeed: MetersPerSecond::fromOptional(Math::averageFloat($streams[StreamType::VELOCITY->value]))->toKmPerHour(),
            maxSpeed: MetersPerSecond::fromOptional(Math::maxFloat($streams[StreamType::VELOCITY->value]))->toKmPerHour(),
            averageHeartRate: Math::average(array_filter($streams[StreamType::HEART_RATE->value])),
            maxHeartRate: Math::max(array_filter($streams[StreamType::HEART_RATE->value])),
            averageCadence: Math::average($streams[StreamType::CADENCE->value]),
            movingTimeInSeconds: (int) $activityLaps->sum(static fn (ActivityLap $lap): int => $lap->getMovingTimeInSeconds()),
            elapsedTimeInSeconds: (int) $activityLaps->sum(static fn (ActivityLap $lap): int => $lap->getElapsedTimeInSeconds()),
            deviceName: $deviceName,
            connectedSensors: null,
            mediaItemIds: MediaItemIds::empty(),
            polyline: StreamMath::encodePolyline($streams),
            routeGeography: RouteGeography::create([]),
            weather: null,
            gearId: null,
            isCommute: false,
            isGroupActivity: false,
            workoutType: null,
            workoutRpe: null,
            workoutFeel: null,
        );

        return ParsedActivityFile::create(
            activity: $activity,
            streams: $this->activityStreamsMapper->fromStreamMap($streams, $activityId),
            laps: $activityLaps,
            drivetrainUsages: ActivityDrivetrainUsages::empty(),
        );
    }

    /**
     * @return array{list<ParsedActivityLap>, array<string, list<mixed>>, ?int}
     */
    private function parseLapsAndStreams(\SimpleXMLElement $activityXml): array
    {
        $startTimestamp = null;
        $streams = [
            StreamType::TIME->value => [],
            StreamType::DISTANCE->value => [],
            StreamType::LAT_LNG->value => [],
            StreamType::ALTITUDE->value => [],
            StreamType::VELOCITY->value => [],
            StreamType::HEART_RATE->value => [],
            StreamType::CADENCE->value => [],
            StreamType::WATTS->value => [],
            StreamType::TEMP->value => [],
        ];
        $laps = [];

        $hasNonZeroAltitude = $this->hasNonZeroAltitude($activityXml);

        $lapIndex = 0;
        // Laps rarely share a trackpoint, so keep track of where the previous one ended. Otherwise the
        // stretch up to the first trackpoint of the next lap is not counted.
        $previousLapEndTime = null;
        $previousLapEndDistance = null;
        foreach ($activityXml->Lap as $lap) {
            $lapAltitudes = [];
            $lapTimes = [];
            $lapDistances = [];

            // A lap can contain multiple <Track> elements (e.g. one per pause/resume).
            foreach ($lap->Track ?? [] as $track) {
                foreach ($track->Trackpoint ?? [] as $trackpoint) {
                    $rawTime = $this->stringChild($trackpoint, 'Time');
                    $time = null !== $rawTime ? SerializableDateTime::fromString($rawTime)->getTimestamp() : null;
                    $startTimestamp ??= $time;
                    $lapTimes[] = $time;

                    $altitude = $this->floatChild($trackpoint, 'AltitudeMeters');
                    // Suunto exports interleave spurious 0-altitudes between real
                    // values; treat exact zeros as missing, but only when the file
                    // has real altitude data to gap fill them from.
                    if ($hasNonZeroAltitude && 0.0 === $altitude) {
                        $altitude = null;
                    }
                    $lapAltitudes[] = $altitude;

                    $distance = $this->floatChild($trackpoint, 'DistanceMeters');
                    $lapDistances[] = $distance;

                    $streams[StreamType::TIME->value][] = null !== $time ? $time - $startTimestamp : null;
                    $streams[StreamType::DISTANCE->value][] = $distance;
                    $streams[StreamType::ALTITUDE->value][] = $altitude;

                    $latitude = $this->floatChild($trackpoint->Position, 'LatitudeDegrees');
                    $longitude = $this->floatChild($trackpoint->Position, 'LongitudeDegrees');
                    // 0/0 ("null island") means no GPS fix (indoor rides, GPS not locked yet).
                    $streams[StreamType::LAT_LNG->value][] = (null !== $latitude && null !== $longitude && (0.0 !== $latitude || 0.0 !== $longitude)) ? [$latitude, $longitude] : null;

                    $streams[StreamType::HEART_RATE->value][] = $this->intChild($trackpoint->HeartRateBpm, 'Value');
                    $streams[StreamType::CADENCE->value][] = $this->intChild($trackpoint, 'Cadence');

                    $tpx = $this->extensionValues($trackpoint);
                    $streams[StreamType::VELOCITY->value][] = isset($tpx['Speed']) ? (float) $tpx['Speed'] : null;
                    $streams[StreamType::WATTS->value][] = isset($tpx['Watts']) ? (int) $tpx['Watts'] : null;
                    $streams[StreamType::TEMP->value][] = isset($tpx['Temperature']) ? (int) round((float) $tpx['Temperature']) : null;
                }
            }

            $parsedLap = $this->buildLap(
                index: $lapIndex++,
                lap: $lap,
                elevationGain: StreamMath::elevationGain($lapAltitudes),
                activeSeconds: StreamMath::activeSeconds([$previousLapEndTime, ...$lapTimes]),
                trackpointDistance: $this->trackpointDistance(
                    distances: $lapDistances,
                    previousLapEndDistance: $previousLapEndDistance,
                ),
            );
            $laps[] = $parsedLap;

            // Laps without trackpoints (e.g. the rests of a pool swim) only have their summary.
            $recordedTimes = array_filter($lapTimes, static fn (?int $time): bool => null !== $time);
            if ([] !== $recordedTimes) {
                $previousLapEndTime = array_last($recordedTimes);
            } elseif (null !== $previousLapEndTime) {
                $previousLapEndTime += $parsedLap->getElapsedTimeInSeconds();
            }

            $recordedDistances = array_filter($lapDistances, static fn (?float $distance): bool => null !== $distance);
            if ([] !== $recordedDistances) {
                $previousLapEndDistance = array_last($recordedDistances);
            } elseif (null !== $previousLapEndDistance) {
                $previousLapEndDistance += $parsedLap->getDistance()->toFloat();
            }
        }

        return [$laps, $streams, $startTimestamp];
    }

    private function buildLap(int $index, \SimpleXMLElement $lap, float $elevationGain, int $activeSeconds, ?float $trackpointDistance): ParsedActivityLap
    {
        $totalTime = $this->floatChild($lap, 'TotalTimeSeconds');
        $totalTimeSeconds = null !== $totalTime ? (int) round($totalTime) : 0;

        // Elapsed time keeps the file's reported total (including pauses/gaps). Moving time is
        // capped at the active time so a recording gap (e.g. two merged rides) can never inflate it.
        $movingTime = null !== $totalTime ? min($totalTimeSeconds, $activeSeconds) : 0;

        // Prefer the recorded cumulative-distance stream; the lap summary field can be wrong in
        // merged files. Fall back to the summary when trackpoints carry no distance.
        $distance = $trackpointDistance ?? $this->floatChild($lap, 'DistanceMeters') ?? 0.0;

        $averageHeartRate = $this->intChild($lap->AverageHeartRateBpm, 'Value');
        $maxHeartRate = $this->intChild($lap->MaximumHeartRateBpm, 'Value');

        return ParsedActivityLap::create(
            lapNumber: $index + 1,
            name: sprintf('Lap %d', $index + 1),
            elapsedTimeInSeconds: $totalTimeSeconds,
            movingTimeInSeconds: $movingTime,
            distance: Meter::from($distance),
            averageSpeed: MetersPerSecond::from($movingTime > 0 ? $distance / $movingTime : 0.0),
            maxSpeed: MetersPerSecond::from($this->floatChild($lap, 'MaximumSpeed') ?? 0.0),
            elevationDifference: Meter::from($elevationGain),
            averageHeartRate: empty($averageHeartRate) ? null : $averageHeartRate,
            maxHeartRate: empty($maxHeartRate) ? null : $maxHeartRate,
            averagePower: null,
            maxPower: null,
            averageCadence: null,
            maxCadence: null,
        );
    }

    /**
     * @param list<?float> $distances
     */
    private function trackpointDistance(array $distances, ?float $previousLapEndDistance): ?float
    {
        $values = array_values(array_filter($distances, static fn (?float $distance): bool => null !== $distance));
        if ([] === $values) {
            return null;
        }

        // Some exporters restart the distance at every lap, there is no previous lap to continue from then.
        $start = null !== $previousLapEndDistance && $previousLapEndDistance <= $values[0] ? $previousLapEndDistance : $values[0];

        return $values[count($values) - 1] - $start;
    }

    /**
     * @return array<string, string>
     */
    private function extensionValues(\SimpleXMLElement $trackpoint): array
    {
        $values = [];
        if (!property_exists($trackpoint->Extensions, 'TPX') || null === $trackpoint->Extensions->TPX) {
            return $values;
        }

        foreach ($trackpoint->Extensions->TPX->children() as $name => $value) {
            $values[$name] = (string) $value;
        }

        return $values;
    }

    private function hasNonZeroAltitude(\SimpleXMLElement $activityXml): bool
    {
        foreach ($activityXml->Lap as $lap) {
            foreach ($lap->Track ?? [] as $track) {
                foreach ($track->Trackpoint ?? [] as $trackpoint) {
                    $altitude = $this->floatChild($trackpoint, 'AltitudeMeters');
                    if (null !== $altitude && 0.0 !== $altitude) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private function sumCalories(\SimpleXMLElement $activity): ?int
    {
        $calories = 0;
        $found = false;
        foreach ($activity->Lap as $lap) {
            if (null !== ($lapCalories = $this->intChild($lap, 'Calories'))) {
                $calories += $lapCalories;
                $found = true;
            }
        }

        return $found ? $calories : null;
    }

    private function stringChild(\SimpleXMLElement $parent, string $child): ?string
    {
        return property_exists($parent, $child) && null !== $parent->{$child} ? (string) $parent->{$child} : null;
    }

    private function floatChild(\SimpleXMLElement $parent, string $child): ?float
    {
        return null !== ($value = $this->stringChild($parent, $child)) ? (float) $value : null;
    }

    private function intChild(\SimpleXMLElement $parent, string $child): ?int
    {
        return null !== ($value = $this->stringChild($parent, $child)) ? (int) $value : null;
    }
}
