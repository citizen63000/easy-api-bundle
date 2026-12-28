<?php

namespace EasyApiBundle\Tests\Services\User;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Persistence\ObjectRepository;
use EasyApiBundle\Services\User\Tracking;
use EasyApiBundle\Tests\Fixtures\Entity\TestConnectionHistory;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use Lexik\Bundle\JWTAuthenticationBundle\Exception\JWTDecodeFailureException;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;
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
        $parameterBag = $this->createMock(ContainerBagInterface::class);
        $parameterBag->method('get')->with(Tracking::CONNECTION_HISTORY_CLASS_PARAMETER)->willReturn(null);
        $container = new ServiceLocator([
            'parameter_bag' => static fn (): mixed => $parameterBag,
        ]);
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

    public function testGetTokenIdentifierUsesSessionStateFromVerifiedPayload(): void
    {
        $tokenManager = $this->createMock(JWTTokenManagerInterface::class);
        $tokenManager->expects(self::once())
            ->method('parse')
            ->with('jwt')
            ->willReturn(['session_state' => 'session-id']);
        $tracking = $this->createTrackingWithTokenManager($tokenManager);

        self::assertSame('session-id', $tracking->getTokenIdentifier('jwt'));
    }

    public function testGetTokenIdentifierFallsBackToPayloadSegment(): void
    {
        $tokenManager = $this->createMock(JWTTokenManagerInterface::class);
        $tokenManager->expects(self::once())
            ->method('parse')
            ->with('header.payload.signature')
            ->willReturn([]);
        $tracking = $this->createTrackingWithTokenManager($tokenManager);

        self::assertSame('payload', $tracking->getTokenIdentifier('header.payload.signature'));
    }

    public function testGetTokenIdentifierRejectsMalformedToken(): void
    {
        $tokenManager = $this->createMock(JWTTokenManagerInterface::class);
        $tokenManager->method('parse')->willReturn([]);
        $tracking = $this->createTrackingWithTokenManager($tokenManager);

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Malformed JWT token.');
        $tracking->getTokenIdentifier('malformed');
    }

    public function testGetTokenIdentifierPropagatesDecodeFailure(): void
    {
        $tokenManager = $this->createMock(JWTTokenManagerInterface::class);
        $tokenManager->method('parse')->willThrowException(new JWTDecodeFailureException(
            JWTDecodeFailureException::UNVERIFIED_TOKEN,
            'Invalid signature'
        ));
        $tracking = $this->createTrackingWithTokenManager($tokenManager);

        $this->expectException(JWTDecodeFailureException::class);
        $this->expectExceptionMessage('Invalid signature');
        $tracking->getTokenIdentifier('jwt');
    }

    public function testGetTokenIdentifierRequiresTokenManager(): void
    {
        $tracking = new Tracking(
            new ServiceLocator([]),
            $this->createMock(LoggerInterface::class)
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('A JWT token manager is required to read the token identifier.');
        $tracking->getTokenIdentifier('jwt');
    }

    private function createTrackingWithTokenManager(JWTTokenManagerInterface $tokenManager): Tracking
    {
        return new Tracking(
            new ServiceLocator([]),
            $this->createMock(LoggerInterface::class),
            null,
            $tokenManager
        );
    }

    private function createContainer(Registry $registry): ServiceLocator
    {
        $parameterBag = $this->createMock(ContainerBagInterface::class);
        $parameterBag->method('get')
            ->with(Tracking::CONNECTION_HISTORY_CLASS_PARAMETER)
            ->willReturn(TestConnectionHistory::class);

        return new ServiceLocator([
            'doctrine' => static fn (): mixed => $registry,
            'parameter_bag' => static fn (): mixed => $parameterBag,
        ]);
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
