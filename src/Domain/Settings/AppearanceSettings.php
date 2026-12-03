<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Application\AppSubTitle;
use App\Domain\Activity\SportType\SportTypesSortingOrder;
use App\Infrastructure\Config\Photos\HidePhotosForSportTypes;
use App\Infrastructure\Localisation\Locale;
use App\Infrastructure\Measurement\UnitSystem;
use App\Infrastructure\Serialization\Input;
use App\Infrastructure\Time\Format\DateAndTimeFormat;

final readonly class AppearanceSettings
{
    private function __construct(
        private ?AppSubTitle $appSubTitle,
        private UnitSystem $unitSystem,
        private Locale $locale,
        private DateAndTimeFormat $dateAndTimeFormat,
        private SportTypesSortingOrder $sportTypesSortingOrder,
        private HidePhotosForSportTypes $hidePhotosForSportTypes,
    ) {
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public static function fromArray(?array $data): self
    {
        $input = Input::from($data ?? []);
        $dateFormat = $input->input('dateFormat') ?? Input::from([]);

        return new self(
            appSubTitle: AppSubTitle::fromOptionalString($input->string('appSubTitle')),
            unitSystem: UnitSystem::tryFrom($input->string('unitSystem') ?? '') ?? UnitSystem::METRIC,
            locale: Locale::tryFrom($input->string('locale') ?? '') ?? Locale::en_US,
            dateAndTimeFormat: DateAndTimeFormat::create(
                dateFormatShort: $dateFormat->string('short') ?? 'd-m-y',
                dateFormatNormal: $dateFormat->string('normal') ?? 'd-m-Y',
                dateFormatLong: $dateFormat->string('long') ?? 'F j, Y',
                timeFormat: $input->roundedInt('timeFormat') ?? 24
            ),
            sportTypesSortingOrder: SportTypesSortingOrder::from($input->strings('sportTypesSortingOrder') ?? []),
            hidePhotosForSportTypes: HidePhotosForSportTypes::fromValues($input->input('photos')?->strings('hidePhotosForSportTypes') ?? []),
        );
    }

    public function getAppSubTitle(): ?AppSubTitle
    {
        return $this->appSubTitle;
    }

    public function getUnitSystem(): UnitSystem
    {
        return $this->unitSystem;
    }

    public function getLocale(): Locale
    {
        return $this->locale;
    }

    public function getDateAndTimeFormat(): DateAndTimeFormat
    {
        return $this->dateAndTimeFormat;
    }

    public function getSportTypesSortingOrder(): SportTypesSortingOrder
    {
        return $this->sportTypesSortingOrder;
    }

    public function getHidePhotosForSportTypes(): HidePhotosForSportTypes
    {
        return $this->hidePhotosForSportTypes;
    }
}
