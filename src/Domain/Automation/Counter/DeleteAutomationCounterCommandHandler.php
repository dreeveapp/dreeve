<?php

declare(strict_types=1);

namespace App\Domain\Automation\Counter;

use App\Infrastructure\CQRS\Command\Command;
use App\Infrastructure\CQRS\Command\CommandHandler;
use App\Infrastructure\CQRS\Command\CouldNotProcessCommand;
use App\Infrastructure\Exception\EntityNotFound;

final readonly class DeleteAutomationCounterCommandHandler implements CommandHandler
{
    public function __construct(
        private AutomationCounterRepository $repository,
        private AutomationCounterUsage $usage,
    ) {
    }

    public function handle(Command $command): void
    {
        assert($command instanceof DeleteAutomationCounter);

        try {
            $counter = $this->repository->find($command->getId());
        } catch (EntityNotFound) {
            throw CouldNotProcessCommand::withReason('This counter no longer exists.');
        }

        if ($this->usage->isUsed($counter)) {
            throw CouldNotProcessCommand::withReason('Remove this counter from automation rules before deleting it.');
        }

        $this->repository->delete($command->getId());
    }
}
