<?php

declare(strict_types=1);

namespace App\Domain\Gear\Sensor;

use App\Infrastructure\Serialization\Input;

final readonly class ConnectedSensor implements \JsonSerializable
{
    /**
     * @param list<SensorType> $sensorTypes
     */
    private function __construct(
        private int $manufacturer,
        private ?int $product,
        private ?int $serialNumber,
        private ?string $name,
        private array $sensorTypes,
    ) {
    }

    public static function create(
        int $manufacturer,
        ?int $product,
        ?int $serialNumber,
        ?string $name,
        SensorType ...$sensorTypes,
    ): self {
        return new self(
            manufacturer: $manufacturer,
            product: $product,
            serialNumber: $serialNumber,
            name: $name,
            sensorTypes: SensorType::sort(array_values(array_unique($sensorTypes, SORT_REGULAR))),
        );
    }

    /**
     * @param array<string, mixed> $value
     */
    public static function fromArray(array $value): ?self
    {
        $input = Input::from($value);
        if (null === $manufacturer = $input->roundedInt('manufacturer')) {
            return null;
        }

        $sensorTypes = array_filter(array_map(
            static fn (mixed $sensorType): ?SensorType => is_string($sensorType) ? SensorType::tryFrom($sensorType) : null,
            $input->array('sensorTypes') ?? [],
        ));

        if ([] === $sensorTypes) {
            return null;
        }

        return self::create(
            $manufacturer,
            $input->roundedInt('product'),
            $input->roundedInt('serialNumber'),
            $input->string('name'),
            ...$sensorTypes,
        );
    }

    public function getId(): SensorId
    {
        return SensorId::fromManufacturerAndSerialNumber(
            manufacturer: $this->manufacturer,
            serialNumber: $this->serialNumber,
            product: $this->product,
        );
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * @return list<SensorType>
     */
    public function getSensorTypes(): array
    {
        return $this->sensorTypes;
    }

    public function hasSensorType(SensorType $sensorType): bool
    {
        return in_array($sensorType, $this->sensorTypes, true);
    }

    public function mergeWith(self $other): self
    {
        return self::create(
            $this->manufacturer,
            $this->product ?? $other->product,
            $this->serialNumber ?? $other->serialNumber,
            $this->name ?? $other->name,
            ...[...$this->sensorTypes, ...$other->sensorTypes],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'manufacturer' => $this->manufacturer,
            'product' => $this->product,
            'serialNumber' => $this->serialNumber,
            'name' => $this->name,
            'sensorTypes' => array_map(static fn (SensorType $sensorType): string => $sensorType->value, $this->sensorTypes),
        ];
    }
}
