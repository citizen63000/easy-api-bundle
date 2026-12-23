<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\EventListener;

use EasyApiBundle\EventListener\JWTAuthenticatedListener;
use EasyApiBundle\Services\User\Tracking;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTAuthenticatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Security\Authenticator\Token\JWTPostAuthenticationToken;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class JWTAuthenticatedListenerTest extends TestCase
{
    private const TOKEN = 'header.payload.signature';

    public function testTrackingIsUpdatedWhenEnabled(): void
    {
        $user = new TestUser();
        $user->setUsername('john');
        $token = new JWTPostAuthenticationToken($user, 'main', ['ROLE_USER'], self::TOKEN);
        $event = new JWTAuthenticatedEvent(['sub' => '123'], $token);
        $request = Request::create('/api/resource', 'GET');
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $tracking = $this->createMock(Tracking::class);
        $tracking->expects(self::once())
            ->method('updateLastAction')
            ->with(
                self::identicalTo($user),
                self::identicalTo($request),
                self::identicalTo(self::TOKEN)
            );

        $listener = new JWTAuthenticatedListener(
            $tracking,
            $requestStack,
            new ParameterBag([Tracking::TRACKING_ENABLE_PARAMETER => true])
        );

        $listener->onJWTAuthenticated($event);

        self::assertSame($request, $requestStack->getCurrentRequest());
        self::assertSame($token, $event->getToken());
        self::assertSame(['sub' => '123'], $event->getPayload());
    }

    public function testTrackingIsNotUpdatedWhenDisabled(): void
    {
        $user = new TestUser();
        $token = new JWTPostAuthenticationToken($user, 'main', ['ROLE_USER'], self::TOKEN);
        $event = new JWTAuthenticatedEvent(['sub' => '123'], $token);
        $requestStack = new RequestStack();
        $requestStack->push(Request::create('/api/resource', 'GET'));

        $tracking = $this->createMock(Tracking::class);
        $tracking->expects(self::never())->method('updateLastAction');

        $listener = new JWTAuthenticatedListener(
            $tracking,
            $requestStack,
            new ParameterBag([Tracking::TRACKING_ENABLE_PARAMETER => false])
        );

        $listener->onJWTAuthenticated($event);

        self::assertSame($token, $event->getToken());
        self::assertSame(['sub' => '123'], $event->getPayload());
    }
}
