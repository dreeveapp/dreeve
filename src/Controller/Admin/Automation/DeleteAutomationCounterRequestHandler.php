<?php

declare(strict_types=1);

namespace App\Controller\Admin\Automation;

use App\Domain\Automation\Counter\AutomationCounterId;
use App\Domain\Automation\Counter\AutomationCounterRepository;
use App\Domain\Automation\Counter\DeleteAutomationCounter;
use App\Infrastructure\Http\Response\HtmlResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[AsController]
final readonly class DeleteAutomationCounterRequestHandler
{
    public function __construct(
        private Environment $twig,
        private AutomationCounterRepository $repository,
    ) {
    }

    #[Route(path: '/admin/automation-counters/{id}/delete', name: 'admin_delete_automation_counter', methods: ['GET'], priority: 10)]
    public function handle(string $id): HtmlResponse
    {
        return new HtmlResponse($this->twig->render('html/admin/page/automation-rules/delete-automation-counter.html.twig', [
            'counter' => $this->repository->find(AutomationCounterId::fromString($id)),
            'dispatchCommand' => DeleteAutomationCounter::getCommandName(),
        ]));
    }
}
