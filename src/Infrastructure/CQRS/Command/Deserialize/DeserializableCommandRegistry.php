<?php

declare(strict_types=1);

namespace App\Infrastructure\CQRS\Command\Deserialize;

use Symfony\Component\DependencyInjection\Attribute\AutowireClassMap;

final readonly class DeserializableCommandRegistry
{
    /** @var array<string, class-string<DeserializableCommand>> */
    private array $commandsByName;

    /**
     * @param array<class-string<DeserializableCommand>> $commandClasses
     */
    public function __construct(
        #[AutowireClassMap('app.deserializable_command')]
        array $commandClasses,
    ) {
        $commandsByName = [];
        foreach ($commandClasses as $class) {
            $name = $class::getCommandName();
            if (isset($commandsByName[$name])) {
                throw new \LogicException(sprintf('Duplicate deserializable command name "%s" on "%s" and "%s".', $name, $commandsByName[$name], $class));
            }
            $commandsByName[$name] = $class;
        }

        $this->commandsByName = $commandsByName;
    }

    /**
     * @return class-string<DeserializableCommand>
     */
    public function resolve(string $name): string
    {
        return $this->commandsByName[$name] ?? throw CouldNotDeserializeCommand::unknownCommand($name);
    }
}
