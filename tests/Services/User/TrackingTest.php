<?php

namespace EasyApiBundle\Tests\Services\User;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Persistence\ObjectRepository;
use EasyApiBundle\Services\User\Tracking;
use EasyApiBundle\Tests\Fixtures\Entity\TestConnectionHistory;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

class TrackingTest extends TestCase
{
    public function testLogConnectionCreatesAndPersistsHistory(): void
    {
        $entityManager = $this->createMock(ObjectManager::class);
        $entityManager->expects(self::once())
            ->method('persist')
            ->with(self::isInstanceOf(TestConnectionHistory::class));
        $entityManager->expects(self::once())->method('flush');
        $registry = $this->createMock(Registry::class);
        $registry->method('getManager')->willReturn($entityManager);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');
        $tracking = new TestableTracking($this->createContainer($registry), $logger);
        $user = new TestUser();
        $request = $this->createRequest();

        $history = $tracking->logConnection($user, $request, 'token', true);

        self::assertInstanceOf(TestConnectionHistory::class, $history);
        self::assertSame($user, $history->getUser());
        self::assertTrue($history->isSso());
        self::assertSame('127.0.0.1', $history->getIp());
        self::assertSame('PHPUnit', $history->getUserAgent());
        self::assertSame('token', $history->getTokenValue());
        self::assertSame($history->getLoginDate(), $history->getLastActionDate());
    }

    public function testMissingHistoryClassIsRejectedByBothMethods(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('getParameter')->with(Tracking::CONNECTION_HISTORY_CLASS_PARAMETER)->willReturn(null);
        $tracking = new TestableTracking($container, $this->createMock(LoggerInterface::class));
        $user = new TestUser();
        $request = $this->createRequest();

        foreach (['logConnection', 'updateLastAction'] as $method) {
            try {
                'logConnection' === $method
                    ? $tracking->logConnection($user, $request, 'token')
                    : $tracking->updateLastAction($user, $request, 'token');
                self::fail('An exception was expected for '.$method);
            } catch (\Exception $exception) {
                self::assertStringContainsString(Tracking::CONNECTION_HISTORY_CLASS_PARAMETER, $exception->getMessage());
            }
        }
    }

    public function testLogConnectionLogsPersistenceFailureAndReturnsHistory(): void
    {
        $entityManager = $this->createMock(ObjectManager::class);
        $entityManager->method('persist')->willThrowException(new \RuntimeException('duplicate'));
        $registry = $this->createMock(Registry::class);
        $registry->method('getManager')->willReturn($entityManager);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with('duplicate');
        $tracking = new TestableTracking($this->createContainer($registry), $logger);

        $history = $tracking->logConnection(new TestUser(), $this->createRequest(), 'token');

        self::assertInstanceOf(TestConnectionHistory::class, $history);
    }

    public function testUpdateLastActionUpdatesExistingHistory(): void
    {
        $user = new TestUser();
        $user->setId(1);
        $history = new TestConnectionHistory();
        $history->setLastActionDate(new \DateTime('2000-01-01 00:00:00'));
        $repository = $this->createMock(ObjectRepository::class);
        $repository->expects(self::once())
            ->method('findOneBy')
            ->with(['user' => 1, 'tokenValue' => 'token-id'])
            ->willReturn($history);
        $entityManager = $this->createMock(ObjectManager::class);
        $entityManager->expects(self::once())->method('persist')->with($history);
        $entityManager->expects(self::once())->method('flush');
        $registry = $this->createMock(Registry::class);
        $registry->method('getRepository')->with(TestConnectionHistory::class)->willReturn($repository);
        $registry->method('getManager')->willReturn($entityManager);
        $tracking = new TestableTracking($this->createContainer($registry), $this->createMock(LoggerInterface::class));

        $tracking->updateLastAction($user, $this->createRequest(), 'jwt');

        self::assertSame(['jwt'], $tracking->tokenIdentifiers);
        self::assertNotSame('2000-01-01 00:00:00', $history->getLastActionDate()->format('Y-m-d H:i:s'));
    }

    public function testUpdateLastActionCreatesMissingHistory(): void
    {
        $user = new TestUser();
        $user->setId(1);
        $repository = $this->createMock(ObjectRepository::class);
        $repository->method('findOneBy')->willReturn(null);
        $entityManager = $this->createMock(ObjectManager::class);
        $entityManager->expects(self::once())
            ->method('persist')
            ->with(self::callback(static fn (object $history): bool => $history instanceof TestConnectionHistory
                && 'token-id' === $history->getTokenValue()));
        $entityManager->expects(self::once())->method('flush');
        $registry = $this->createMock(Registry::class);
        $registry->method('getRepository')->willReturn($repository);
        $registry->method('getManager')->willReturn($entityManager);
        $tracking = new TestableTracking($this->createContainer($registry), $this->createMock(LoggerInterface::class));

        $tracking->updateLastAction($user, $this->createRequest(), 'jwt');

        self::assertSame(['jwt'], $tracking->tokenIdentifiers);
    }

    private function createContainer(Registry $registry): ContainerInterface
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('getParameter')
            ->with(Tracking::CONNECTION_HISTORY_CLASS_PARAMETER)
            ->willReturn(TestConnectionHistory::class);
        $container->method('get')->with('doctrine')->willReturn($registry);

        return $container;
    }

    private function createRequest(): Request
    {
        return Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'PHPUnit',
        ]);
    }
}

class TestableTracking extends Tracking
{
    public array $tokenIdentifiers = [];

    public function getTokenIdentifier(string $token)
    {
        $this->tokenIdentifiers[] = $token;

        return 'token-id';
    }
}
