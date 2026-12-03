<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Application\Import\StravaImport\ImportActivities\ActivitiesToSkipDuringImport;
use App\Application\Import\StravaImport\ImportActivities\ActivityVisibilitiesToImport;
use App\Application\Import\StravaImport\ImportActivities\NumberOfNewActivitiesToProcessPerImport;
use App\Application\Import\StravaImport\ImportActivities\SkipActivitiesRecordedBefore;
use App\Domain\Activity\SportType\SportTypesToImport;
use App\Domain\Strava\Webhook\WebhookConfig;
use App\Infrastructure\Serialization\Input;

final readonly class ImportSettings
{
    private function __construct(
        private NumberOfNewActivitiesToProcessPerImport $numberOfNewActivitiesToProcessPerImport,
        private SportTypesToImport $sportTypesToImport,
        private ActivityVisibilitiesToImport $activityVisibilitiesToImport,
        private ActivitiesToSkipDuringImport $activitiesToSkipDuringImport,
        private ?SkipActivitiesRecordedBefore $skipActivitiesRecordedBefore,
        private bool $importSegmentDetails,
        private bool $skipImageDownloadDuringImport,
        private WebhookConfig $webhookConfig,
    ) {
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public static function fromArray(?array $data): self
    {
        $input = Input::from($data ?? []);
        $activitiesToSkip = array_values(array_filter(
            $input->array('activitiesToSkipDuringImport') ?? [],
            static fn (mixed $id): bool => is_string($id) && '' !== trim($id)
        ));
        $webhooks = $input->input('webhooks') ?? Input::from([]);

        return new self(
            numberOfNewActivitiesToProcessPerImport: NumberOfNewActivitiesToProcessPerImport::fromInt($input->int('numberOfNewActivitiesToProcessPerImport') ?? 250),
            sportTypesToImport: SportTypesToImport::from($input->strings('sportTypesToImport') ?? []),
            activityVisibilitiesToImport: ActivityVisibilitiesToImport::from($input->strings('activityVisibilitiesToImport') ?? []),
            activitiesToSkipDuringImport: ActivitiesToSkipDuringImport::from($activitiesToSkip),
            skipActivitiesRecordedBefore: SkipActivitiesRecordedBefore::fromOptionalString($input->string('skipActivitiesRecordedBefore')),
            importSegmentDetails: $input->bool('optInToSegmentDetailImport') ?? false,
            skipImageDownloadDuringImport: $input->bool('skipImageDownloadDuringImport') ?? false,
            webhookConfig: WebhookConfig::fromArray([
                'enabled' => $webhooks->bool('enabled') ?? false,
                'verifyToken' => $webhooks->string('verifyToken'),
                'checkIntervalInMinutes' => $webhooks->int('checkIntervalInMinutes') ?? 1,
            ]),
        );
    }

    public function getNumberOfNewActivitiesToProcessPerImport(): NumberOfNewActivitiesToProcessPerImport
    {
        return $this->numberOfNewActivitiesToProcessPerImport;
    }

    public function getSportTypesToImport(): SportTypesToImport
    {
        return $this->sportTypesToImport;
    }

    public function getActivityVisibilitiesToImport(): ActivityVisibilitiesToImport
    {
        return $this->activityVisibilitiesToImport;
    }

    public function getActivitiesToSkipDuringImport(): ActivitiesToSkipDuringImport
    {
        return $this->activitiesToSkipDuringImport;
    }

    public function getSkipActivitiesRecordedBefore(): ?SkipActivitiesRecordedBefore
    {
        return $this->skipActivitiesRecordedBefore;
    }

    public function shouldImportSegmentDetails(): bool
    {
        return $this->importSegmentDetails;
    }

    public function shouldSkipImageDownloadDuringImport(): bool
    {
        return $this->skipImageDownloadDuringImport;
    }

    public function getWebhookConfig(): WebhookConfig
    {
        return $this->webhookConfig;
    }
}
