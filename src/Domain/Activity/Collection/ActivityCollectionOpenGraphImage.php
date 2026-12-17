<?php

declare(strict_types=1);

namespace App\Domain\Activity\Collection;

use App\Application\PageMetadata\OpenGraphCard;
use App\Application\PageMetadata\OpenGraphImageCanvas;
use App\Application\PageMetadata\OpenGraphImageTheme;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Measurement\ProvideMeasurementFormats;
use App\Infrastructure\Time\Format\ProvideTimeFormats;
use App\Infrastructure\ValueObject\String\KernelProjectDir;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ActivityCollectionOpenGraphImage
{
    use ProvideMeasurementFormats;
    use ProvideTimeFormats;

    public function __construct(
        private SettingsRepository $settingsRepository,
        private TranslatorInterface $translator,
        private HttpClientInterface $httpClient,
        private KernelProjectDir $kernelProjectDir,
    ) {
    }

    public function render(
        ActivityCollectionWithActivities $activityCollectionWithActivities,
        OpenGraphImageTheme $theme,
    ): string {
        $general = $this->settingsRepository->general();
        $unitSystem = $this->settingsRepository->appearance()->getUnitSystem();
        $activityCollection = $activityCollectionWithActivities->getActivityCollection();

        $profilePicture = null;
        if ('' !== ($profilePictureUrl = (string) $general->getProfilePictureUrl())) {
            try {
                $profilePicture = $this->httpClient->request('GET', $profilePictureUrl, ['max_duration' => 3])->getContent();
            } catch (ExceptionInterface) {
            }
        }

        $date = $activityCollectionWithActivities->getStartDate()->translatedFormat('F j, Y');
        if ($activityCollectionWithActivities->getNumberOfDays() > 1) {
            $date .= ' - '.$activityCollectionWithActivities->getEndDate()->translatedFormat('F j, Y');
        }

        return (new OpenGraphImageCanvas(kernelProjectDir: $this->kernelProjectDir))->draw(
            card: new OpenGraphCard(
                theme: $theme,
                athleteName: (string) $general->getAthlete()->getName(),
                profilePicture: $profilePicture,
                subtitle: sprintf(
                    '%s · %s',
                    $activityCollection->getType()->trans($this->translator),
                    $date,
                ),
                title: $activityCollection->getName(),
                stats: [
                    $this->translator->trans('Activities') => $this->formatNumber(count($activityCollectionWithActivities->getActivities()), 0),
                    $this->translator->trans('Distance') => $this->formatUnitWithSymbol($activityCollectionWithActivities->getDistance()->toUnitSystem($unitSystem), 0),
                    $this->translator->trans('Moving time') => $this->formatDurationAsHumanString($activityCollectionWithActivities->getMovingTime()->toInt()),
                    $this->translator->trans('Elevation') => $this->formatUnitWithSymbol($activityCollectionWithActivities->getElevation()->toUnitSystem($unitSystem), 0),
                ],
                statsValueY: 550,
                statsValueSize: 30,
            ),
        );
    }
}
