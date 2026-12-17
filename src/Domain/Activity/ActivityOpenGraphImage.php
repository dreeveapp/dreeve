<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use App\Application\PageMetadata\OpenGraphCard;
use App\Application\PageMetadata\OpenGraphImageCanvas;
use App\Application\PageMetadata\OpenGraphImageTheme;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Measurement\ProvideMeasurementFormats;
use App\Infrastructure\ValueObject\String\KernelProjectDir;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ActivityOpenGraphImage
{
    use ProvideMeasurementFormats;

    public function __construct(
        private SettingsRepository $settingsRepository,
        private TranslatorInterface $translator,
        private HttpClientInterface $httpClient,
        private KernelProjectDir $kernelProjectDir,
    ) {
    }

    public function render(
        Activity $activity,
        OpenGraphImageTheme $theme,
    ): string {
        $general = $this->settingsRepository->general();
        $unitSystem = $this->settingsRepository->appearance()->getUnitSystem();

        $profilePicture = null;
        if ('' !== ($profilePictureUrl = (string) $general->getProfilePictureUrl())) {
            try {
                $profilePicture = $this->httpClient->request('GET', $profilePictureUrl, ['max_duration' => 3])->getContent();
            } catch (ExceptionInterface) {
            }
        }

        return (new OpenGraphImageCanvas(kernelProjectDir: $this->kernelProjectDir))->draw(
            card: new OpenGraphCard(
                theme: $theme,
                athleteName: (string) $general->getAthlete()->getName(),
                profilePicture: $profilePicture,
                subtitle: sprintf(
                    '%s · %s',
                    $activity->getSportType()->transSingular($this->translator),
                    $activity->getStartDate()->translatedFormat('F j, Y'),
                ),
                title: $activity->getName(),
                stats: [
                    $this->translator->trans('Distance') => $this->formatUnitWithSymbol(
                        $activity->getDistance()->toUnitSystem($unitSystem),
                        $activity->getSportType()->getActivityType()->getDistancePrecision(),
                    ),
                    $this->translator->trans('Moving time') => $activity->getMovingTimeFormatted(),
                    $this->translator->trans('Elevation') => $this->formatUnitWithSymbol($activity->getElevation()->toUnitSystem($unitSystem), 0),
                ],
                statsValueY: 550,
                statsValueSize: 40,
            ),
        );
    }
}
