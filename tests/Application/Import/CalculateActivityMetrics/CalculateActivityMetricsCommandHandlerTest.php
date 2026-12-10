<?php

declare(strict_types=1);

namespace App\Tests\Application\Import\CalculateActivityMetrics;

use App\Application\Import\CalculateActivityMetrics\CalculateActivityMetrics;
use App\Application\Import\CalculateActivityMetrics\CalculateActivityMetricsCommandHandler;
use App\Application\Import\CalculateActivityMetrics\Pipeline\CalculateActivityExplorerTiles;
use App\Application\Import\CalculateActivityMetrics\Pipeline\CalculateActivityMetricsStep;
use App\Application\Import\CalculateActivityMetrics\Pipeline\CalculateActivityRouteSignatures;
use App\Application\Import\CalculateActivityMetrics\Pipeline\CalculateActivitySplits;
use App\Application\Import\CalculateActivityMetrics\Pipeline\CalculateBestActivityEfforts;
use App\Application\Import\CalculateActivityMetrics\Pipeline\CalculateBestStreamAverages;
use App\Application\Import\CalculateActivityMetrics\Pipeline\CalculateCombinedStreams;
use App\Application\Import\CalculateActivityMetrics\Pipeline\CalculateCustomSegmentEfforts;
use App\Application\Import\CalculateActivityMetrics\Pipeline\CalculateGap;
use App\Application\Import\CalculateActivityMetrics\Pipeline\CalculateMovingStream;
use App\Application\Import\CalculateActivityMetrics\Pipeline\CalculateNormalizedPower;
use App\Application\Import\CalculateActivityMetrics\Pipeline\CalculateStreamValueDistribution;
use App\Infrastructure\CQRS\Command\Bus\CommandBus;
use App\Tests\ContainerTestCase;
use App\Tests\SpyOutput;

class CalculateActivityMetricsCommandHandlerTest extends ContainerTestCase
{
    private CommandBus $commandBus;

    public function testHandle(): void
    {
        $output = new SpyOutput();

        $this->commandBus->dispatch(new CalculateActivityMetrics($output));
        $this->assertSame('', (string) $output);
    }

    public function testStepsAreRegisteredInOrder(): void
    {
        /** @var iterable<CalculateActivityMetricsStep> $steps */
        $steps = new \ReflectionProperty(CalculateActivityMetricsCommandHandler::class, 'steps')->getValue($this->getContainer()->get(CalculateActivityMetricsCommandHandler::class));

        $stepClasses = [];
        foreach ($steps as $step) {
            $stepClasses[] = $step::class;
        }

        $this->assertSame([
            CalculateMovingStream::class,
            CalculateBestActivityEfforts::class,
            CalculateBestStreamAverages::class,
            CalculateCombinedStreams::class,
            CalculateActivitySplits::class,
            CalculateGap::class,
            CalculateNormalizedPower::class,
            CalculateStreamValueDistribution::class,
            CalculateActivityRouteSignatures::class,
            CalculateCustomSegmentEfforts::class,
            CalculateActivityExplorerTiles::class,
        ], $stepClasses);
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->commandBus = $this->getContainer()->get(CommandBus::class);
    }
}
