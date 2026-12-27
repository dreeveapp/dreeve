<?php

declare(strict_types=1);

namespace App\Domain\Import\FileParser;

use App\Domain\Activity\Activity;
use App\Domain\Activity\ActivityIdFactory;
use App\Domain\Activity\ActivityName;
use App\Domain\Activity\ImportSource;
use App\Domain\Activity\Math;
use App\Domain\Activity\Route\RouteGeography;
use App\Domain\Activity\SportType\SportType;
use App\Domain\Activity\Stream\StreamType;
use App\Domain\Activity\WorkoutRpe;
use App\Domain\Activity\WorldType;
use App\Domain\Gear\Sensor\ConnectedSensor;
use App\Domain\Gear\Sensor\ConnectedSensors;
use App\Domain\Import\FileParser\Fit\FitDevice;
use App\Domain\Import\FileParser\Fit\FitGearChanges;
use App\Domain\Import\FileParser\Fit\FitManufacturer;
use App\Domain\Import\FileParser\Fit\FitNikeSession;
use App\Domain\Import\FileParser\Fit\FitProduct;
use App\Domain\Import\FileParser\Fit\FitSportType;
use App\Domain\Import\FileParser\Fit\FitStrapHeartRate;
use App\Domain\Import\FileParser\Fit\FitTimestamp;
use App\Domain\Import\SupportedFileExtension;
use App\Domain\Media\MediaItemIds;
use App\Infrastructure\Measurement\Length\Kilometer;
use App\Infrastructure\Measurement\Length\Meter;
use App\Infrastructure\Measurement\Velocity\MetersPerSecond;
use App\Infrastructure\Process\ProcessFactory;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Geography\Coordinate;
use App\Infrastructure\ValueObject\Geography\GeoMath;
use App\Infrastructure\ValueObject\Geography\Latitude;
use App\Infrastructure\ValueObject\Geography\Longitude;
use App\Infrastructure\ValueObject\String\ExternalReferenceId;
use App\Infrastructure\ValueObject\Time\SerializableTimezone;

final readonly class FitFileParser implements ActivityFileParser
{
    private const float MAX_AVG_POWER_DEVIANCE = 0.1;
    // A multi-sport file groups its legs with transition sessions, they carry no sport of their own.
    private const int FIT_SPORT_TRANSITION = 3;
    private const int FIT_SPORT_MULTISPORT = 18;

    public function __construct(
        private ActivityIdFactory $activityIdFactory,
        private ActivityLapsMapper $activityLapsMapper,
        private ProcessFactory $processFactory,
        private ActivityStreamsMapper $activityStreamsMapper,
        private ?SerializableTimezone $timezone,
    ) {
    }

    public function supportedExtension(): SupportedFileExtension
    {
        return SupportedFileExtension::FIT;
    }

    public function parse(RawActivityFile $file): ParsedActivityFile
    {
        $process = $this->processFactory->create(['fit-tool']);
        $process->setInput($file->getContents());
        $process->run();

        if (!$process->isSuccessful()) {
            throw new CouldNotParseActivityFile(message: sprintf('fit-tool could not decode "%s": %s', $file->getPath()->getFilename(), trim($process->getErrorOutput())), activityFile: $file);
        }

        $output = $process->getOutput();

        /** @var list<array<string, mixed>> $records */
        $records = [];
        /** @var list<array<string, mixed>> $lapMessages */
        $lapMessages = [];
        /** @var list<array<string, mixed>> $hrMessages */
        $hrMessages = [];
        /** @var list<array<string, mixed>> $deviceInfoMessages */
        $deviceInfoMessages = [];
        /** @var list<array<string, mixed>> $eventMessages */
        $eventMessages = [];
        /** @var list<array<string, mixed>> $sessionMessages */
        $sessionMessages = [];
        /** @var array<string, mixed>|null $workout */
        $workout = null;
        $productName = null;
        $manufacturer = null;
        $productId = null;

        $hasMessages = false;
        foreach (array_filter(explode("\n", $output)) as $line) {
            $hasMessages = true;
            $message = Json::decode($line);
            $fields = $message['fields'] ?? [];
            $input = Input::from($fields);
            switch ($message['name'] ?? null) {
                case 'record':
                    $records[] = $fields;
                    break;
                case 'lap':
                    $lapMessages[] = $fields;
                    break;
                case 'hr':
                    $hrMessages[] = $fields;
                    break;
                case 'device_info':
                    $deviceInfoMessages[] = $fields;
                    break;
                case 'event':
                    $eventMessages[] = $fields;
                    break;
                case 'session':
                    $sessionMessages[] = $fields;
                    break;
                case 'workout':
                    $workout ??= $fields;
                    break;
                case 'file_id':
                    $manufacturerId = $input->roundedInt('manufacturer');
                    $manufacturer ??= null !== $manufacturerId ? FitManufacturer::fromId($manufacturerId) : null;
                    $productId ??= $input->roundedInt('product');
                    break;
            }
            $productName ??= $input->string('product_name');
        }

        if (!$hasMessages) {
            throw new CouldNotParseActivityFile(message: sprintf('No FIT messages found in "%s"', $file->getPath()->getFilename()), activityFile: $file);
        }

        $deviceName = match (true) {
            !$manufacturer instanceof FitManufacturer => $productName,
            $manufacturer->hasUnreliableProductName() => $manufacturer->getName(),
            null !== $productId => FitProduct::create(
                manufacturer: $manufacturer,
                productId: $productId,
            )->getName() ?? $productName ?? $manufacturer->getName(),
            default => $productName ?? $manufacturer->getName(),
        };

        if ([] === $records && [] === $sessionMessages) {
            throw new CouldNotParseActivityFile(message: sprintf('No FIT "record" messages found in "%s"', $file->getPath()->getFilename()), activityFile: $file);
        }

        $sportsInFile = [];
        foreach ($sessionMessages as $sessionMessage) {
            $sport = Input::from($sessionMessage)->roundedInt('sport');
            if (null === $sport || self::FIT_SPORT_TRANSITION === $sport) {
                continue;
            }
            $sportsInFile[$sport] = $sport;
        }

        if (count($sportsInFile) > 1 || isset($sportsInFile[self::FIT_SPORT_MULTISPORT])) {
            throw new CouldNotParseActivityFile(message: sprintf('Multi-sport FIT file "%s" import not supported, each leg needs to be imported as a separate file', $file->getPath()->getFilename()), activityFile: $file);
        }

        $sessionFields = $sessionMessages[0] ?? [];
        if (FitManufacturer::NIKE === $manufacturer?->getId()) {
            $sessionFields = FitNikeSession::fromMessage($sessionFields)->toArray();
        }
        $session = Input::from($sessionFields);

        $startTimestamp = $session->roundedInt('start_time') ?? Input::from($records[0] ?? [])->roundedInt('timestamp');
        if (null === $startTimestamp) {
            throw new CouldNotParseActivityFile(message: sprintf('Could not determine start time in "%s"', $file->getPath()->getFilename()), activityFile: $file);
        }

        $sport = $session->roundedInt('sport');
        $subSport = $session->roundedInt('sub_sport');
        $sportType = FitSportType::fromSession(
            sport: $sport,
            subSport: $subSport,
            sportProfileName: $session->string('sport_profile_name'),
        )->toSportType();

        if (!$sportType instanceof SportType) {
            throw new CouldNotParseActivityFile(message: sprintf('Unsupported FIT sport %s (sub sport %s)', $sport ?? 'null', $subSport ?? 'null'), activityFile: $file);
        }

        $streamMap = $this->buildStreams(
            records: FitStrapHeartRate::fromHrMessages($hrMessages)->mergeIntoRecords($this->mergeRecordsByTimestamp($records)),
            startTimestamp: $startTimestamp
        );
        $activityId = $this->activityIdFactory->random();
        $work = $session->float('total_work');
        $totalAscent = $session->float('total_ascent');
        $totalDescent = $session->float('total_descent');
        $averageHeartRate = $session->roundedInt('avg_heart_rate');
        $maxHeartRate = $session->roundedInt('max_heart_rate');
        $workoutRpe = $session->roundedInt('workout_rpe');
        $startDateTime = FitTimestamp::fromSeconds($startTimestamp)->toSerializableDateTime($this->timezone ?? SerializableTimezone::UTC());
        $workoutInput = Input::from($workout ?? []);
        $workoutName = $workoutInput->string('wkt_name');
        $activityName = null !== $workoutName ? ActivityName::fromString($workoutName) : ActivityName::from($startDateTime, $sportType);

        $activity = Activity::create(
            activityId: $activityId,
            startDateTime: $startDateTime,
            sportType: $sportType,
            worldType: WorldType::fromDeviceAndActivityName(
                deviceName: $deviceName,
                activityName: (string) $activityName
            ),
            importSource: ImportSource::FIT_FILE,
            externalReferenceId: ExternalReferenceId::fromString($file->getPath()->getFilename()),
            name: $activityName,
            description: $workoutInput->string('wkt_description'),
            distance: Kilometer::from(round(($session->float('total_distance') ?? 0.0) / 1000, 3)),
            elevation: Meter::from(round(null !== $totalAscent && $totalAscent > 0 ? $totalAscent : StreamMath::elevationGain($streamMap[StreamType::ALTITUDE->value]))),
            descent: Meter::from(round(null !== $totalDescent && $totalDescent > 0 ? $totalDescent : StreamMath::descent($streamMap[StreamType::ALTITUDE->value]))),
            startingCoordinate: $this->resolveStartingCoordinate($session, $streamMap),
            calories: $session->roundedInt('total_calories'),
            kilojoules: null !== $work ? (int) round($work / 1000) : null,
            averagePower: $this->resolveAveragePower(
                session: $session,
                wattsStream: $streamMap[StreamType::WATTS->value]
            ),
            maxPower: $session->roundedInt('max_power') ?? Math::max($streamMap[StreamType::WATTS->value]),
            averageSpeed: $this->resolveAverageSpeed(
                session: $session,
                velocityStream: $streamMap[StreamType::VELOCITY->value]
            )->toKmPerHour(),
            maxSpeed: MetersPerSecond::fromOptional($session->float('enhanced_max_speed') ?? $session->float('max_speed') ?? Math::maxFloat($streamMap[StreamType::VELOCITY->value]))->toKmPerHour(),
            averageHeartRate: StreamMath::averageHeartRateWithoutDropouts(
                heartRates: $streamMap[StreamType::HEART_RATE->value],
                reportedAverage: $averageHeartRate,
            ),
            maxHeartRate: null !== $maxHeartRate && $maxHeartRate > 0 ? $maxHeartRate : Math::max(array_filter($streamMap[StreamType::HEART_RATE->value])),
            averageCadence: $session->roundedInt('avg_cadence') ?? Math::average($streamMap[StreamType::CADENCE->value]),
            movingTimeInSeconds: (int) round($this->resolveMovingTime($session) ?? 0.0),
            elapsedTimeInSeconds: $session->roundedInt('total_elapsed_time') ?? 0,
            deviceName: $deviceName,
            connectedSensors: $this->resolveConnectedSensors($deviceInfoMessages),
            mediaItemIds: MediaItemIds::empty(),
            polyline: StreamMath::encodePolyline($streamMap),
            routeGeography: RouteGeography::create([]),
            weather: null,
            gearId: null,
            isCommute: false,
            isGroupActivity: false,
            workoutType: null,
            workoutRpe: null !== $workoutRpe ? WorkoutRpe::fromFitValue($workoutRpe) : null,
            workoutFeel: $session->roundedInt('workout_feel'),
        );

        return ParsedActivityFile::create(
            activity: $activity,
            streams: $this->activityStreamsMapper->fromStreamMap($streamMap, $activityId),
            laps: $this->activityLapsMapper->map($this->buildParsedLaps($lapMessages), $activityId),
            drivetrainUsages: FitGearChanges::fromEventMessages(
                eventMessages: $eventMessages,
                startTimestamp: $startTimestamp,
            )->toDrivetrainUsages(
                timeStream: $streamMap[StreamType::TIME->value],
                activityId: $activityId,
            ),
        );
    }

    /**
     * @param list<array<string, mixed>> $lapMessages
     *
     * @return list<ParsedActivityLap>
     */
    private function buildParsedLaps(array $lapMessages): array
    {
        return array_map(
            function (array $fields, int $index): ParsedActivityLap {
                $lap = Input::from($fields);
                $averageHeartRate = $lap->roundedInt('avg_heart_rate');
                $maxHeartRate = $lap->roundedInt('max_heart_rate');

                return ParsedActivityLap::create(
                    lapNumber: $index + 1,
                    name: sprintf('Lap %d', $index + 1),
                    elapsedTimeInSeconds: $lap->roundedInt('total_elapsed_time') ?? 0,
                    movingTimeInSeconds: (int) round($this->resolveMovingTime($lap) ?? 0.0),
                    distance: Meter::from($lap->float('total_distance') ?? 0.0),
                    averageSpeed: MetersPerSecond::from($this->resolveLapAverageSpeed($lap)),
                    maxSpeed: MetersPerSecond::from($lap->float('enhanced_max_speed') ?? $lap->float('max_speed') ?? 0.0),
                    elevationDifference: Meter::from($lap->float('total_ascent') ?? 0.0),
                    averageHeartRate: 0 !== $averageHeartRate ? $averageHeartRate : null,
                    maxHeartRate: 0 !== $maxHeartRate ? $maxHeartRate : null,
                    averagePower: $lap->roundedInt('avg_power'),
                    maxPower: $lap->roundedInt('max_power'),
                    averageCadence: $lap->roundedInt('avg_cadence'),
                    maxCadence: $lap->roundedInt('max_cadence'),
                );
            },
            $lapMessages,
            array_keys($lapMessages),
        );
    }

    private function resolveLapAverageSpeed(Input $lap): float
    {
        if (null !== $speed = $this->averageSpeedFromMovingTime($lap)) {
            return $speed;
        }

        if (null !== $averageSpeed = $lap->float('enhanced_avg_speed') ?? $lap->float('avg_speed')) {
            return $averageSpeed;
        }

        // Laps without a speed summary (e.g. Huawei Health exports) still
        // carry distance and timer time; derive the average from those.
        $totalDistance = $lap->float('total_distance');
        $totalTimerTime = $lap->float('total_timer_time');
        if (null !== $totalDistance && null !== $totalTimerTime && $totalTimerTime > 0.0) {
            return $totalDistance / $totalTimerTime;
        }

        return 0.0;
    }

    /**
     * @param list<array<string, mixed>> $deviceInfoMessages
     */
    private function resolveConnectedSensors(array $deviceInfoMessages): ?ConnectedSensors
    {
        if ([] === $deviceInfoMessages) {
            return null;
        }

        return ConnectedSensors::fromSensors(...array_filter(array_map(
            static fn (array $fields): ?ConnectedSensor => FitDevice::fromFields($fields)->toConnectedSensor(),
            $this->mergeDeviceInfoByDeviceIndex($deviceInfoMessages),
        )));
    }

    /**
     * @param list<array<string, mixed>> $deviceInfoMessages
     *
     * @return list<array<string, mixed>>
     */
    private function mergeDeviceInfoByDeviceIndex(array $deviceInfoMessages): array
    {
        $merged = [];

        foreach ($deviceInfoMessages as $position => $fields) {
            $deviceIndex = Input::from($fields)->roundedInt('device_index');
            $key = null !== $deviceIndex ? 'index-'.$deviceIndex : 'unindexed-'.$position;

            foreach ($fields as $field => $value) {
                if (null === $value) {
                    continue;
                }
                $merged[$key][$field] ??= $value;
            }
        }

        return array_values($merged);
    }

    /**
     * Some devices (e.g. Bosch eBike head units) split a single point in time
     * across several "record" messages, each carrying only a subset of fields
     * (one with speed/power, another with only heart rate, ...). Collapse
     * consecutive records that share a timestamp into one logical record.
     *
     * @param list<array<string, mixed>> $records
     *
     * @return list<array<string, mixed>>
     */
    private function mergeRecordsByTimestamp(array $records): array
    {
        $merged = [];
        $previousTimestamp = null;

        foreach ($records as $record) {
            $timestamp = Input::from($record)->roundedInt('timestamp');
            if ([] === $merged || null === $timestamp || $timestamp !== $previousTimestamp) {
                $merged[] = $record;
                $previousTimestamp = $timestamp;
                continue;
            }

            $target = array_key_last($merged);
            foreach ($record as $field => $value) {
                if (null !== $value) {
                    $merged[$target][$field] = $value;
                }
            }
        }

        return $merged;
    }

    /**
     * @param list<array<string, mixed>> $records
     *
     * @return array<string, list<mixed>>
     */
    private function buildStreams(array $records, int $startTimestamp): array
    {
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

        foreach ($records as $fields) {
            $record = Input::from($fields);
            $timestamp = $record->roundedInt('timestamp');
            $streams[StreamType::TIME->value][] = null !== $timestamp ? $timestamp - $startTimestamp : null;
            $streams[StreamType::DISTANCE->value][] = $record->float('distance');

            $latitude = $record->float('position_lat');
            $longitude = $record->float('position_long');
            $streams[StreamType::LAT_LNG->value][] = (null !== $latitude && null !== $longitude && (0.0 !== $latitude || 0.0 !== $longitude))
                ? [GeoMath::semicirclesToDegrees($latitude), GeoMath::semicirclesToDegrees($longitude)]
                : null;

            $streams[StreamType::ALTITUDE->value][] = $record->float('enhanced_altitude') ?? $record->float('altitude');
            $streams[StreamType::VELOCITY->value][] = $record->float('enhanced_speed') ?? $record->float('speed');
            $streams[StreamType::HEART_RATE->value][] = $record->roundedInt('heart_rate');
            $streams[StreamType::CADENCE->value][] = $record->roundedInt('cadence');
            $streams[StreamType::WATTS->value][] = $record->roundedInt('power');
            $streams[StreamType::TEMP->value][] = $record->roundedInt('temperature');
        }

        return $streams;
    }

    /**
     * Some exporters (e.g. Huawei Health via Health Sync) omit the session speed
     * summaries entirely; fall back to the FIT-spec definition of avg_speed
     * (total distance over timer time), then to the velocity stream.
     *
     * @param list<mixed> $velocityStream
     */
    private function resolveAverageSpeed(Input $session, array $velocityStream): MetersPerSecond
    {
        if (null !== $speed = $this->averageSpeedFromMovingTime($session)) {
            return MetersPerSecond::from($speed);
        }

        if (null !== $averageSpeed = $session->float('enhanced_avg_speed') ?? $session->float('avg_speed')) {
            return MetersPerSecond::from($averageSpeed);
        }

        $totalDistance = $session->float('total_distance');
        $totalTimerTime = $session->float('total_timer_time');
        if (null !== $totalDistance && null !== $totalTimerTime && $totalTimerTime > 0.0) {
            return MetersPerSecond::from($totalDistance / $totalTimerTime);
        }

        return MetersPerSecond::fromOptional(Math::averageFloat($velocityStream));
    }

    /**
     * @param list<mixed> $wattsStream
     */
    private function resolveAveragePower(Input $session, array $wattsStream): ?int
    {
        $sessionAverage = $session->roundedInt('avg_power');
        $streamAverage = Math::average($wattsStream);

        if (null === $streamAverage || null === $sessionAverage) {
            return $sessionAverage ?? $streamAverage;
        }

        // Some head units (e.g. Bosch) exclude zero-power samples from the session
        // average. When it deviates too far from the stream average, trust the stream.
        if (abs($sessionAverage - $streamAverage) / max($streamAverage, 1) > self::MAX_AVG_POWER_DEVIANCE) {
            return $streamAverage;
        }

        return $sessionAverage;
    }

    private function resolveMovingTime(Input $message): ?float
    {
        return $message->float('total_moving_time') ?? $message->float('total_timer_time');
    }

    private function averageSpeedFromMovingTime(Input $message): ?float
    {
        $totalDistance = $message->float('total_distance');
        $totalMovingTime = $message->float('total_moving_time');
        if (null === $totalDistance || null === $totalMovingTime || $totalMovingTime <= 0.0) {
            return null;
        }

        return $totalDistance / $totalMovingTime;
    }

    /**
     * @param array<string, list<mixed>> $streams
     */
    private function resolveStartingCoordinate(Input $session, array $streams): ?Coordinate
    {
        $latitude = $session->float('start_position_lat');
        $longitude = $session->float('start_position_long');
        // Indoor/virtual activities (e.g. Zwift) leave the session start position
        // at 0/0 ("null island"); fall through to the first GPS record instead.
        if (null !== $latitude && null !== $longitude && (0.0 !== $latitude || 0.0 !== $longitude)) {
            return Coordinate::createFromLatAndLng(
                latitude: Latitude::fromString((string) GeoMath::semicirclesToDegrees($latitude)),
                longitude: Longitude::fromString((string) GeoMath::semicirclesToDegrees($longitude)),
            );
        }

        return StreamMath::firstCoordinate($streams);
    }
}
