<?php

declare(strict_types=1);

namespace App\Domain\Automation\Counter;

use App\Infrastructure\CQRS\Command\Command;
use App\Infrastructure\CQRS\Command\CommandHandler;
use App\Infrastructure\CQRS\Command\CouldNotProcessCommand;
use App\Infrastructure\Exception\EntityNotFound;

final readonly class SaveAutomationCounterCommandHandler implements CommandHandler
{
    public function __construct(
        private AutomationCounterRepository $repository,
    ) {
    }

    public function handle(Command $command): void
    {
        assert($command instanceof SaveAutomationCounter);

        try {
            $counter = null === $command->getId()
                ? AutomationCounter::create(
                    AutomationCounterId::random(),
                    $command->getName(),
                    $command->getCurrentValue(),
                )
                : $this->repository->find($command->getId())->withState(
                    $command->getName(),
                    $command->getCurrentValue(),
                );
        } catch (EntityNotFound) {
            throw CouldNotProcessCommand::withReason('This counter no longer exists.');
        } catch (\InvalidArgumentException $exception) {
            throw CouldNotProcessCommand::withReason($exception->getMessage());
        }

        $existing = $this->repository->findByName($counter->getName());
        if (null !== $existing && (string) $existing->getId() !== (string) $counter->getId()) {
            throw CouldNotProcessCommand::withReason('A counter with this name already exists.');
        }

        if (null === $command->getId()) {
            $this->repository->add($counter);

            return;
        }

        $this->repository->update($counter);
    }
}
