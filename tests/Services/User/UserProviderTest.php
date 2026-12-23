<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Services\User;

use Doctrine\ORM\EntityManagerInterface;
use EasyApiBundle\Services\User\UserProvider;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\UserInterface;

class UserProviderTest extends TestCase
{
    public function testSupportsClassAcceptsConfiguredClassAndSubclassesOnly(): void
    {
        $provider = $this->createProvider();

        self::assertTrue($provider->supportsClass(TestUser::class));
        self::assertTrue($provider->supportsClass(SpecializedTestUser::class));
        self::assertFalse($provider->supportsClass(\stdClass::class));
    }

    public function testLoadUserByIdentifierReturnsUserFoundByLocalFinder(): void
    {
        $user = $this->createUser('alice');
        $provider = $this->createProvider(['alice' => $user]);

        $result = $provider->loadUserByIdentifier('alice');

        self::assertSame($user, $result);
        self::assertSame(['alice'], $provider->requestedIdentifiers);
    }

    public function testLoadUserByUsernameReturnsUserFoundByLocalFinder(): void
    {
        $user = $this->createUser('alice');
        $provider = $this->createProvider(['alice' => $user]);

        $result = $provider->loadUserByUsername('alice');

        self::assertSame($user, $result);
        self::assertSame(['alice'], $provider->requestedIdentifiers);
    }

    public function testLoadUserByIdentifierRejectsMissingUser(): void
    {
        $provider = $this->createProvider();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('User with identifier "missing" does not exist.');

        $provider->loadUserByIdentifier('missing');
    }

    public function testRefreshUserReturnsReloadedUser(): void
    {
        $originalUser = $this->createUser('alice');
        $reloadedUser = $this->createUser('alice');
        $provider = $this->createProvider(['alice' => $reloadedUser]);

        $result = $provider->refreshUser($originalUser);

        self::assertSame($reloadedUser, $result);
        self::assertNotSame($originalUser, $result);
        self::assertSame(['alice'], $provider->requestedIdentifiers);
    }

    public function testRefreshUserRejectsUnsupportedUserClass(): void
    {
        $provider = $this->createProvider();
        $user = $this->createMock(UserInterface::class);
        $exception = null;

        try {
            $provider->refreshUser($user);
        } catch (UnsupportedUserException $caughtException) {
            $exception = $caughtException;
        }

        self::assertInstanceOf(UnsupportedUserException::class, $exception);
        self::assertStringContainsString('Expected an instance of ', $exception->getMessage());
        self::assertSame([], $provider->requestedIdentifiers);
    }

    public function testRefreshUserRejectsUserThatCannotBeReloaded(): void
    {
        $user = $this->createUser('missing');
        $provider = $this->createProvider();
        $exception = null;

        try {
            $provider->refreshUser($user);
        } catch (\Exception $caughtException) {
            $exception = $caughtException;
        }

        self::assertInstanceOf(\Exception::class, $exception);
        self::assertSame('User with username "missing" could not be reloaded.', $exception->getMessage());
        self::assertSame(['missing'], $provider->requestedIdentifiers);
    }

    /**
     * @param array<string, UserInterface> $users
     */
    private function createProvider(array $users = []): InMemoryUserProvider
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('getRepository');

        return new InMemoryUserProvider($entityManager, TestUser::class, $users);
    }

    private function createUser(string $username): TestUser
    {
        $user = new TestUser();
        $user->setUsername($username);

        return $user;
    }
}

class InMemoryUserProvider extends UserProvider
{
    /** @var array<string, UserInterface> */
    private array $users;

    /** @var string[] */
    public array $requestedIdentifiers = [];

    /**
     * @param array<string, UserInterface> $users
     */
    public function __construct(EntityManagerInterface $entityManager, string $userClass, array $users)
    {
        parent::__construct($entityManager, $userClass);
        $this->users = $users;
    }

    protected function findUser(string $username): ?UserInterface
    {
        $this->requestedIdentifiers[] = $username;

        return $this->users[$username] ?? null;
    }
}

class SpecializedTestUser extends TestUser
{
}
