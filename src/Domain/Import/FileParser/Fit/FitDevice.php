<?php

declare(strict_types=1);

namespace App\Domain\Import\FileParser\Fit;

use App\Domain\Gear\Sensor\ConnectedSensor;
use App\Domain\Gear\Sensor\SensorType;

final readonly class FitDevice
{
    private const int SOURCE_TYPE_ANTPLUS = 1;
    private const int SOURCE_TYPE_BLUETOOTH_LOW_ENERGY = 3;

    private const int ANTPLUS_BIKE_POWER = 11;
    private const int ANTPLUS_ENVIRONMENT_SENSOR_LEGACY = 12;
    private const int ANTPLUS_MULTI_SPORT_SPEED_DISTANCE = 15;
    private const int ANTPLUS_FITNESS_EQUIPMENT = 17;
    private const int ANTPLUS_ENV_SENSOR = 25;
    private const int ANTPLUS_MUSCLE_OXYGEN = 31;
    private const int ANTPLUS_SHIFTING = 34;
    private const int ANTPLUS_BIKE_LIGHT_MAIN = 35;
    private const int ANTPLUS_BIKE_LIGHT_SHARED = 36;
    private const int ANTPLUS_BIKE_RADAR = 40;
    private const int ANTPLUS_BIKE_AERO = 46;
    private const int ANTPLUS_HEART_RATE = 120;
    private const int ANTPLUS_BIKE_SPEED_CADENCE = 121;
    private const int ANTPLUS_BIKE_CADENCE = 122;
    private const int ANTPLUS_BIKE_SPEED = 123;
    private const int ANTPLUS_STRIDE_SPEED_DISTANCE = 124;

    private const int BLE_HEART_RATE = 1;
    private const int BLE_BIKE_POWER = 2;
    private const int BLE_BIKE_SPEED_CADENCE = 3;
    private const int BLE_BIKE_SPEED = 4;
    private const int BLE_BIKE_CADENCE = 5;
    private const int BLE_FOOTPOD = 6;
    private const int BLE_BIKE_TRAINER = 7;

    /**
     * @param array<string, mixed> $fields
     */
    private function __construct(
        private array $fields,
    ) {
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function fromFields(array $fields): self
    {
        return new self($fields);
    }

    public function getSensorType(): ?SensorType
    {
        if (null !== $antPlusDeviceType = $this->readInt('antplus_device_type')) {
            return $this->fromAntPlus($antPlusDeviceType);
        }
        if (null !== $bleDeviceType = $this->readInt('ble_device_type')) {
            return $this->fromBluetoothLowEnergy($bleDeviceType);
        }
        if (null !== $this->readInt('local_device_type')) {
            return null;
        }
        if (null !== $this->readInt('ant_device_type')) {
            return null;
        }

        $deviceType = $this->readInt('device_type');
        if (null === $deviceType) {
            return null;
        }

        return match ($this->readInt('source_type')) {
            self::SOURCE_TYPE_ANTPLUS => $this->fromAntPlus($deviceType),
            self::SOURCE_TYPE_BLUETOOTH_LOW_ENERGY => $this->fromBluetoothLowEnergy($deviceType),
            default => null,
        };
    }

    public function toConnectedSensor(): ?ConnectedSensor
    {
        if (!($sensorType = $this->getSensorType()) instanceof SensorType) {
            return null;
        }
        if (null === $manufacturerId = $this->readInt('manufacturer')) {
            return null;
        }

        $manufacturer = FitManufacturer::fromId($manufacturerId);

        $productId = $this->readInt('product');
        $product = null !== $productId ? FitProduct::create(
            manufacturer: $manufacturer,
            productId: $productId,
        ) : null;

        return ConnectedSensor::create(
            manufacturer: $manufacturer->getId(),
            product: $product?->getId(),
            serialNumber: $this->readInt('serial_number'),
            name: $product?->getName() ?? $manufacturer->getName(),
            sensorTypes: $sensorType,
        );
    }

    private function fromAntPlus(int $deviceType): ?SensorType
    {
        return match ($deviceType) {
            self::ANTPLUS_HEART_RATE => SensorType::HEART_RATE_MONITOR,
            self::ANTPLUS_BIKE_POWER => SensorType::POWER_METER,
            self::ANTPLUS_BIKE_SPEED_CADENCE => SensorType::SPEED_CADENCE_SENSOR,
            self::ANTPLUS_BIKE_SPEED => SensorType::SPEED_SENSOR,
            self::ANTPLUS_BIKE_CADENCE => SensorType::CADENCE_SENSOR,
            self::ANTPLUS_STRIDE_SPEED_DISTANCE, self::ANTPLUS_MULTI_SPORT_SPEED_DISTANCE => SensorType::FOOT_POD,
            self::ANTPLUS_FITNESS_EQUIPMENT => SensorType::SMART_TRAINER,
            self::ANTPLUS_MUSCLE_OXYGEN => SensorType::MUSCLE_OXYGEN_SENSOR,
            self::ANTPLUS_SHIFTING => SensorType::ELECTRONIC_SHIFTING,
            self::ANTPLUS_BIKE_RADAR => SensorType::BIKE_RADAR,
            self::ANTPLUS_BIKE_LIGHT_MAIN, self::ANTPLUS_BIKE_LIGHT_SHARED => SensorType::BIKE_LIGHT,
            self::ANTPLUS_ENV_SENSOR, self::ANTPLUS_ENVIRONMENT_SENSOR_LEGACY => SensorType::TEMPERATURE_SENSOR,
            self::ANTPLUS_BIKE_AERO => SensorType::AERO_SENSOR,
            default => null,
        };
    }

    private function fromBluetoothLowEnergy(int $deviceType): ?SensorType
    {
        return match ($deviceType) {
            self::BLE_HEART_RATE => SensorType::HEART_RATE_MONITOR,
            self::BLE_BIKE_POWER => SensorType::POWER_METER,
            self::BLE_BIKE_SPEED_CADENCE => SensorType::SPEED_CADENCE_SENSOR,
            self::BLE_BIKE_SPEED => SensorType::SPEED_SENSOR,
            self::BLE_BIKE_CADENCE => SensorType::CADENCE_SENSOR,
            self::BLE_FOOTPOD => SensorType::FOOT_POD,
            self::BLE_BIKE_TRAINER => SensorType::SMART_TRAINER,
            default => null,
        };
    }

    private function readInt(string $key): ?int
    {
        return is_numeric($this->fields[$key] ?? null) ? (int) round((float) $this->fields[$key]) : null;
    }
}
