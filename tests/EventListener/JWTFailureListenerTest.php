<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\EventListener;

use EasyApiBundle\EventListener\JWTFailureListener;
use EasyApiBundle\Exception\ApiProblemException;
use EasyApiBundle\Util\ApiProblem;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationFailureEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTExpiredEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTInvalidEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTNotFoundEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

final class JWTFailureListenerTest extends TestCase
{
    /**
     * @dataProvider failureEventProvider
     */
    public function testFailureEventThrowsUnauthorizedApiProblem(
        string $eventClass,
        string $method,
        string $expectedError
    ): void {
        $event = new $eventClass(
            new AuthenticationException('Authentication failed'),
            new Response(),
            Request::create('/api/resource')
        );
        $listener = new JWTFailureListener();

        try {
            $listener->{$method}($event);
            self::fail('The listener must throw an ApiProblemException.');
        } catch (ApiProblemException $exception) {
            self::assertSame(Response::HTTP_UNAUTHORIZED, $exception->getStatusCode());
            self::assertSame(Response::HTTP_UNAUTHORIZED, $exception->getApiProblem()->getStatusCode());
            self::assertSame('API Problem', $exception->getMessage());
            self::assertSame(
                [ApiProblem::PREFIX.$expectedError],
                $exception->getApiProblem()->getErrors()
            );
        }
    }

    public static function failureEventProvider(): iterable
    {
        yield 'authentication failure' => [
            AuthenticationFailureEvent::class,
            'onAuthenticationFailureResponse',
            ApiProblem::AUTHENTICATION_FAILURE,
        ];
        yield 'invalid JWT' => [
            JWTInvalidEvent::class,
            'onJWTInvalid',
            ApiProblem::JWT_INVALID,
        ];
        yield 'missing JWT' => [
            JWTNotFoundEvent::class,
            'onJWTNotFound',
            ApiProblem::JWT_NOT_FOUND,
        ];
        yield 'expired JWT' => [
            JWTExpiredEvent::class,
            'onJWTExpired',
            ApiProblem::JWT_EXPIRED,
        ];
    }
}
