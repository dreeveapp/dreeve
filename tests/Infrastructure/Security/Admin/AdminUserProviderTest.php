<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security\Admin;

use App\Infrastructure\Security\Admin\AdminPasswordHash;
use App\Infrastructure\Security\Admin\AdminUserName;
use App\Infrastructure\Security\Admin\AdminUserProvider;
use App\Infrastructure\Security\Oidc\OidcConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;

class AdminUserProviderTest extends TestCase
{
    private const string PASSWORD_HASH = '$2y$04$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    public function testLoadUserByIdentifier(): void
    {
        $provider = new AdminUserProvider(
            AdminUserName::fromString('admin'),
            AdminPasswordHash::fromString(self::PASSWORD_HASH),
            OidcConfig::fromStrings('', '', '', ''),
        );

        $user = $provider->loadUserByIdentifier('admin');

        $this->assertEquals('admin', $user->getUserIdentifier());
        $this->assertEquals(self::PASSWORD_HASH, $user->getPassword());
        $this->assertEquals(['ROLE_ADMIN'], $user->getRoles());
    }

    #[DataProvider('provideUnusablePasswordHashes')]
    public function testLoadUserByIdentifierItShouldThrowWhenPasswordHashIsUnusable(string $passwordHash): void
    {
        $provider = new AdminUserProvider(
            AdminUserName::fromString('admin'),
            AdminPasswordHash::fromString($passwordHash),
            OidcConfig::fromStrings('', '', '', ''),
        );

        $this->expectExceptionObject(new UserNotFoundException(''));

        $provider->loadUserByIdentifier('admin');
    }

    #[DataProvider('provideUnusablePasswordHashes')]
    public function testLoadUserByIdentifierWithoutPasswordHashWhenOidcIsEnabled(string $passwordHash): void
    {
        $provider = new AdminUserProvider(
            AdminUserName::fromString('admin'),
            AdminPasswordHash::fromString($passwordHash),
            OidcConfig::fromStrings('https://idp.example.com', 'dreeve', 'secret', 'athlete@example.com'),
        );

        $user = $provider->loadUserByIdentifier('admin');

        $this->assertEquals('admin', $user->getUserIdentifier());
        $this->assertSame('', $user->getPassword());
        $this->assertEquals(['ROLE_ADMIN'], $user->getRoles());
    }

    public function testLoadUserByIdentifierItShouldThrowWhenIdentifierDoesNotMatch(): void
    {
        $provider = new AdminUserProvider(
            AdminUserName::fromString('admin'),
            AdminPasswordHash::fromString(self::PASSWORD_HASH),
            OidcConfig::fromStrings('', '', '', ''),
        );

        $this->expectExceptionObject(new UserNotFoundException(''));

        $provider->loadUserByIdentifier('someone-else');
    }

    public function testRefreshUserAndSupportsClass(): void
    {
        $provider = new AdminUserProvider(
            AdminUserName::fromString('admin'),
            AdminPasswordHash::fromString(self::PASSWORD_HASH),
            OidcConfig::fromStrings('', '', '', ''),
        );

        $user = $provider->refreshUser(new InMemoryUser('admin', self::PASSWORD_HASH, ['ROLE_ADMIN']));

        $this->assertEquals('admin', $user->getUserIdentifier());
        $this->assertEquals(self::PASSWORD_HASH, $user->getPassword());
        $this->assertEquals(['ROLE_ADMIN'], $user->getRoles());

        $this->assertTrue($provider->supportsClass(InMemoryUser::class));
        $this->assertFalse($provider->supportsClass(UserInterface::class));
    }

    public function testRefreshUserItShouldThrowWhenUserIsNotSupported(): void
    {
        $provider = new AdminUserProvider(
            AdminUserName::fromString('admin'),
            AdminPasswordHash::fromString(self::PASSWORD_HASH),
            OidcConfig::fromStrings('', '', '', ''),
        );

        $this->expectExceptionObject(new UnsupportedUserException(''));

        $provider->refreshUser($this->createStub(UserInterface::class));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnusablePasswordHashes(): iterable
    {
        yield 'empty' => [''];
        yield 'documented placeholder' => ['replace-me'];
        yield 'k8s placeholder' => ['CHANGE-ME'];
    }
}
