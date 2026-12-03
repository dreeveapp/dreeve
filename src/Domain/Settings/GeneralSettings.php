<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Application\ProfilePictureUrl;
use App\Domain\Athlete\Athlete;
use App\Domain\Athlete\AthleteBirthDate;
use App\Domain\Athlete\HeartRateZone\HeartRateZoneConfiguration;
use App\Domain\Athlete\MaxHeartRate\MaxHeartRateFormulas;
use App\Domain\Athlete\RestingHeartRate\RestingHeartRateFormulas;
use App\Infrastructure\Serialization\Input;

final readonly class GeneralSettings
{
    private function __construct(
        private ?ProfilePictureUrl $profilePictureUrl,
        private Athlete $athlete,
        private HeartRateZoneConfiguration $heartRateZoneConfiguration,
    ) {
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public static function fromArray(?array $data): self
    {
        $data ??= [];
        $input = Input::from($data);

        $birthday = $input->string('birthday');
        if (null === $birthday) {
            throw AthleteHasNotBeenConfigured::because('A "birthday" is required for the athlete in the general settings');
        }

        $firstName = $data['firstName'] ?? null;
        if (!is_string($firstName) || '' === trim($firstName)) {
            throw AthleteHasNotBeenConfigured::because('A "firstName" is required for the athlete in the general settings');
        }

        $lastName = $data['lastName'] ?? null;
        if (!is_string($lastName) || '' === trim($lastName)) {
            throw AthleteHasNotBeenConfigured::because('A "lastName" is required for the athlete in the general settings');
        }

        $maxHeartRateFormula = $input->string('maxHeartRateFormula') ?? $input->array('maxHeartRateFormula');
        if (null === $maxHeartRateFormula) {
            throw AthleteHasNotBeenConfigured::because('A "maxHeartRateFormula" is required for the athlete in the general settings');
        }

        $restingHeartRateFormula = $input->array('restingHeartRateFormula')
            ?? $input->string('restingHeartRateFormula')
            ?? $input->int('restingHeartRateFormula')
            ?? 'heuristicAgeBased';

        $athleteBirthDate = AthleteBirthDate::fromString($birthday);

        return new self(
            profilePictureUrl: ProfilePictureUrl::fromOptionalString($input->string('profilePictureUrl')),
            athlete: Athlete::create(
                athleteId: substr(hash('sha256', sprintf('%s|%s|%s', $firstName, $lastName, $athleteBirthDate->format('Y-m-d'))), 0, 12),
                birthDate: $athleteBirthDate,
                firstName: $firstName,
                lastName: $lastName,
                gender: $input->string('gender'),
                maxHeartRateFormula: new MaxHeartRateFormulas()->determineFormula($maxHeartRateFormula),
                restingHeartRateFormula: new RestingHeartRateFormulas()->determineFormula($restingHeartRateFormula),
            ),
            heartRateZoneConfiguration: HeartRateZoneConfiguration::fromArray($input->array('heartRateZones') ?? []),
        );
    }

    public function getProfilePictureUrl(): ?ProfilePictureUrl
    {
        return $this->profilePictureUrl;
    }

    public function getAthlete(): Athlete
    {
        return $this->athlete;
    }

    public function getHeartRateZoneConfiguration(): HeartRateZoneConfiguration
    {
        return $this->heartRateZoneConfiguration;
    }
}
