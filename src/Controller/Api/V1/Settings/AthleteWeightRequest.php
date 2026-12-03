<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Settings;

use App\Infrastructure\Serialization\Input;
use App\Infrastructure\Serialization\Json;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

#[Exclude]
final readonly class AthleteWeightRequest
{
    public const string DATE_FORMAT = '!Y-m-d';

    private function __construct(
        private float $weight,
        private SerializableDateTime $on,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        try {
            $payload = Json::decode($request->getContent());
        } catch (\JsonException) {
            throw new BadRequestHttpException('The request body must be a valid JSON object.');
        }

        if (!is_array($payload)) {
            throw new BadRequestHttpException('The request body must be a valid JSON object.');
        }

        $input = Input::from($payload);
        $weight = $input->float('weight');
        if (null === $weight || $weight <= 0) {
            throw new BadRequestHttpException('"weight" must be a positive number.');
        }

        $on = $input->string('on') ?? throw new BadRequestHttpException('"on" is required.');

        try {
            $onDate = SerializableDateTime::createFromFormat(self::DATE_FORMAT, $on);
        } catch (\InvalidArgumentException) {
            throw new BadRequestHttpException('"on" must be a date in YYYY-MM-DD format.');
        }

        return new self(
            weight: $weight,
            on: $onDate,
        );
    }

    public function getWeight(): float
    {
        return $this->weight;
    }

    public function getOn(): SerializableDateTime
    {
        return $this->on;
    }
}
