<?php

declare(strict_types=1);

namespace App\Infrastructure\DependencyInjection\CQRS;

use App\Infrastructure\CQRS\CanNotRegisterCQRSHandler;
use App\Infrastructure\CQRS\HandlerBuilderType;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final readonly class RegisterCQRSHandlersPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        foreach (HandlerBuilderType::cases() as $handlerBuilderType) {
            $handlerSuffix = $handlerBuilderType->value;
            $disallowedObjectSuffix = str_replace('Handler', '', $handlerSuffix);

            foreach (array_keys($container->findTaggedServiceIds($handlerBuilderType->tag())) as $serviceId) {
                $definition = $container->getDefinition($serviceId);
                /** @var class-string $handlerFqcn */
                $handlerFqcn = $container->getParameterBag()->resolveValue($definition->getClass() ?? $serviceId);

                if (!str_ends_with($handlerFqcn, $handlerSuffix)) {
                    throw new CanNotRegisterCQRSHandler(sprintf('Fqcn "%s" does not end with "%s"', $handlerFqcn, $handlerSuffix));
                }

                $handleParamFqcn = substr($handlerFqcn, 0, -strlen($handlerSuffix));
                if (!class_exists($handleParamFqcn)) {
                    throw new CanNotRegisterCQRSHandler(sprintf('No corresponding object for %s "%s" found. Expected namespace: %s', $handlerSuffix, $handlerFqcn, $handleParamFqcn));
                }
                if (str_ends_with($handleParamFqcn, $disallowedObjectSuffix)) {
                    throw new CanNotRegisterCQRSHandler(sprintf('Object name cannot end with "%s"', $disallowedObjectSuffix));
                }

                $definition->addTag('messenger.message_handler', [
                    'handles' => $handleParamFqcn,
                    'method' => 'handle',
                    'bus' => $handlerBuilderType->bus(),
                ]);
            }
        }
    }
}
