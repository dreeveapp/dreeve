<?php

declare(strict_types=1);

namespace App\Controller\Admin\Automation;

use App\Domain\Automation\Counter\AutomationCounterRepository;
use App\Domain\Automation\Counter\SaveAutomationCounter;
use App\Infrastructure\Http\Response\HtmlResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[AsController]
final readonly class ManageAutomationCountersRequestHandler
{
    public function __construct(
        private Environment $twig,
        private AutomationCounterRepository $repository,
    ) {
    }

    #[Route(path: '/admin/automation-counters', name: 'admin_manage_automation_counters', methods: ['GET'], priority: 10)]
    public function handle(): HtmlResponse
    {
        return new HtmlResponse($this->twig->render('html/admin/page/automation-rules/manage-automation-counters.html.twig', [
            'counters' => $this->repository->findAll(),
            'saveCommand' => SaveAutomationCounter::getCommandName(),
        ]));
    }
}
