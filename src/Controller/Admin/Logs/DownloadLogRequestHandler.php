<?php

declare(strict_types=1);

namespace App\Controller\Admin\Logs;

use App\Domain\Import\ImportMode;
use App\Infrastructure\Logging\AvailableLogFiles;
use App\Infrastructure\Logging\LogChannel;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Routing\Requirement\Requirement;

#[AsController]
final readonly class DownloadLogRequestHandler
{
    public function __construct(
        private AvailableLogFiles $availableLogFiles,
        private ImportMode $importMode,
    ) {
    }

    #[Route(
        path: '/admin/logs/{channel}/{date}/download',
        name: 'admin_download_log',
        requirements: ['channel' => new EnumRequirement(LogChannel::class), 'date' => Requirement::DATE_YMD],
        methods: ['GET'],
        priority: 10,
    )]
    public function handle(LogChannel $channel, string $date): StreamedResponse
    {
        if (!$channel->isAvailableFor($this->importMode)) {
            throw new NotFoundHttpException('Page not found');
        }

        $logFile = $this->availableLogFiles->findFor(
            channel: $channel,
            date: SerializableDateTime::createFromFormat('!Y-m-d', $date),
        );

        return new StreamedResponse(
            function () use ($logFile): void {
                set_time_limit(0);
                $this->availableLogFiles->passThrough($logFile);
            },
            Response::HTTP_OK,
            [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Length' => (string) $logFile->getSizeInBytes(),
                'Content-Disposition' => HeaderUtils::makeDisposition(
                    disposition: HeaderUtils::DISPOSITION_ATTACHMENT,
                    filename: $logFile->getFilename(),
                ),
            ],
        );
    }
}
