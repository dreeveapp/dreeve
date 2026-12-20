<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Localisation;

use App\Domain\Settings\SettingsName;
use App\Domain\Settings\SettingsRepository;
use App\Infrastructure\Localisation\AppLocaleListener;
use App\Infrastructure\Localisation\Locale;
use App\Tests\ContainerTestCase;
use Carbon\Carbon;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Translation\LocaleSwitcher;

class AppLocaleListenerTest extends ContainerTestCase
{
    private string $originalLocale;

    public function testItShouldApplyTheConfiguredLocaleForMainRequests(): void
    {
        $localeSwitcher = $this->createMock(LocaleSwitcher::class);
        $localeSwitcher
            ->expects($this->once())
            ->method('setLocale')
            ->with('nl_BE');

        $listener = new AppLocaleListener($this->settingsRepositoryFor(Locale::nl_BE), $localeSwitcher);

        $request = Request::create('/admin');

        $listener->onKernelRequest(new RequestEvent(
            kernel: $this->createStub(HttpKernelInterface::class),
            request: $request,
            requestType: HttpKernelInterface::MAIN_REQUEST,
        ));

        $this->assertSame('nl_BE', $request->getLocale());
        $this->assertSame('nl_BE', Carbon::getLocale());
    }

    public function testItShouldDoNothingForSubRequests(): void
    {
        $localeSwitcher = $this->createMock(LocaleSwitcher::class);
        $localeSwitcher
            ->expects($this->never())
            ->method('setLocale');

        $listener = new AppLocaleListener($this->settingsRepositoryFor(Locale::nl_BE), $localeSwitcher);

        $listener->onKernelRequest(new RequestEvent(
            kernel: $this->createStub(HttpKernelInterface::class),
            request: Request::create('/admin'),
            requestType: HttpKernelInterface::SUB_REQUEST,
        ));
    }

    public function testItShouldApplyTheConfiguredLocaleForCommandsThatRequireTheDatabase(): void
    {
        $localeSwitcher = $this->createMock(LocaleSwitcher::class);
        $localeSwitcher
            ->expects($this->once())
            ->method('setLocale')
            ->with('nl_BE');

        $listener = new AppLocaleListener($this->settingsRepositoryFor(Locale::nl_BE), $localeSwitcher);

        $listener->onConsoleCommand(new ConsoleCommandEvent(
            command: new RequiresDatabaseCommandStub('app:stub'),
            input: new StringInput(''),
            output: new BufferedOutput(),
        ));

        $this->assertSame('nl_BE', Carbon::getLocale());
    }

    public function testItShouldDoNothingForCommandsThatDoNotRequireTheDatabase(): void
    {
        $localeSwitcher = $this->createMock(LocaleSwitcher::class);
        $localeSwitcher
            ->expects($this->never())
            ->method('setLocale');

        $listener = new AppLocaleListener($this->settingsRepositoryFor(Locale::nl_BE), $localeSwitcher);

        $listener->onConsoleCommand(new ConsoleCommandEvent(
            command: new Command('app:other'),
            input: new StringInput(''),
            output: new BufferedOutput(),
        ));
    }

    public function testItShouldDoNothingForBlockedCommands(): void
    {
        $localeSwitcher = $this->createMock(LocaleSwitcher::class);
        $localeSwitcher
            ->expects($this->never())
            ->method('setLocale');

        $listener = new AppLocaleListener($this->settingsRepositoryFor(Locale::nl_BE), $localeSwitcher);

        $event = new ConsoleCommandEvent(
            command: new RequiresDatabaseCommandStub('app:stub'),
            input: new StringInput(''),
            output: new BufferedOutput(),
        );
        $event->disableCommand();

        $listener->onConsoleCommand($event);
    }

    private function settingsRepositoryFor(Locale $locale): SettingsRepository
    {
        $settingsRepository = $this->getContainer()->get(SettingsRepository::class);
        $settingsRepository->save(SettingsName::LOCALE, $locale->value);

        return $settingsRepository;
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->originalLocale = Carbon::getLocale();
    }

    #[\Override]
    protected function tearDown(): void
    {
        Carbon::setLocale($this->originalLocale);

        parent::tearDown();
    }
}
