<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\FinishSetupRequestHandler;
use App\Domain\Activity\ActivityIdRepository;
use App\Domain\Activity\ActivityRepository;
use App\Domain\Activity\ActivityWithRawData;
use App\Tests\ContainerTestCase;
use App\Tests\Domain\Activity\ActivityBuilder;
use App\Tests\MatchesVersionlessSnapshots;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

class FinishSetupRequestHandlerTest extends ContainerTestCase
{
    use MatchesVersionlessSnapshots;

    private FinishSetupRequestHandler $finishSetupRequestHandler;

    public function testHandleWhenNotReady(): void
    {
        $this->assertMatchesHtmlSnapshot((string) $this->finishSetupRequestHandler->handle()->getContent());
    }

    public function testHandleRedirectsWhenTheAppIsReady(): void
    {
        $this->getContainer()->get(ActivityRepository::class)->add(ActivityWithRawData::fromState(
            ActivityBuilder::fromDefaults()->build(),
            [],
        ));

        $response = $this->finishSetupRequestHandler->handle();

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/', $response->getTargetUrl());
        $this->assertSame(Response::HTTP_FOUND, $response->getStatusCode());
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->finishSetupRequestHandler = new FinishSetupRequestHandler(
            $this->getContainer()->get(ActivityIdRepository::class),
            $this->getContainer()->get(Environment::class),
        );
    }
}
