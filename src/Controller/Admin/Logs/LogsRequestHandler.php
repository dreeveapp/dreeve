<?php

declare(strict_types=1);

namespace App\Controller\Admin\Logs;

use App\Domain\Import\ImportMode;
use App\Infrastructure\Http\Response\HtmlResponse;
use App\Infrastructure\Logging\AvailableLogFiles;
use App\Infrastructure\Logging\LogChannel;
use App\Infrastructure\ValueObject\Time\SerializableDateTime;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Routing\Requirement\Requirement;
use Twig\Environment;

#[AsController]
final readonly class LogsRequestHandler
{
    public function __construct(
        private Environment $twig,
        private AvailableLogFiles $availableLogFiles,
        private ImportMode $importMode,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Route(path: '/admin/logs', name: 'admin_logs', methods: ['GET'], priority: 10)]
    public function index(): RedirectResponse
    {
        return new RedirectResponse($this->urlGenerator->generate('admin_logs_channel', [
            'channel' => LogChannel::ERRORS->value,
        ]));
    }

    #[Route(
        path: '/admin/logs/{channel}/{date}',
        name: 'admin_logs_channel',
        requirements: ['channel' => new EnumRequirement(LogChannel::class), 'date' => Requirement::DATE_YMD],
        defaults: ['date' => null],
        methods: ['GET'],
        priority: 10,
    )]
    public function handle(LogChannel $channel, ?string $date): HtmlResponse
    {
        if (!$channel->isAvailableFor($this->importMode)) {
            throw new NotFoundHttpException('Page not found');
        }

        $logFiles = $this->availableLogFiles->findAllFor($channel);
        $logFile = null === $date ? ($logFiles[0] ?? null) : $this->availableLogFiles->findFor(
            channel: $channel,
            date: SerializableDateTime::createFromFormat('!Y-m-d', $date),
        );

        return new HtmlResponse($this->twig->render('html/admin/page/logs/logs.html.twig', [
            'channel' => $channel,
            'logFiles' => $logFiles,
            'logFile' => $logFile,
            'content' => $logFile ? $this->availableLogFiles->readTail($logFile) : null,
        ]));
    }
}
