<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\EventListener;

use EasyApiBundle\EventListener\ApiExceptionSubscriber;
use EasyApiBundle\Exception\ApiProblemException;
use EasyApiBundle\Util\ApiProblem;
use Gedmo\Exception\UnexpectedValueException;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

final class ApiExceptionSubscriberTest extends TestCase
{
    public function testSubscribesToKernelExceptionWithPriority(): void
    {
        self::assertSame(
            [KernelEvents::EXCEPTION => ['onKernelException', -1]],
            ApiExceptionSubscriber::getSubscribedEvents()
        );
    }

    public function testHttpExceptionIsConvertedToProblemResponseAndPreservesHeaders(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::never())->method('error');
        $headers = [
            'Allow' => 'GET, POST',
            'WWW-Authenticate' => 'Bearer realm="api"',
            'Retry-After' => '120',
            'X-Error-Id' => 'error-123',
        ];

        $event = $this->dispatch(
            new HttpException(Response::HTTP_NOT_FOUND, 'Not Found', null, $headers),
            $logger
        );

        $this->assertProblemResponse(
            $event,
            Response::HTTP_NOT_FOUND,
            ['errors' => [ApiProblem::PREFIX.'Not Found']],
            $headers
        );
    }

    public function testAuthenticationExceptionIsConvertedToUnauthorizedProblem(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::never())->method('error');

        $event = $this->dispatch(new AuthenticationException('Invalid credentials.'), $logger);

        $this->assertProblemResponse(
            $event,
            Response::HTTP_UNAUTHORIZED,
            ['errors' => [ApiProblem::PREFIX.'Invalid credentials.']]
        );
    }

    public function testAccessDeniedExceptionIsConvertedToForbiddenProblem(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::never())->method('error');

        $event = $this->dispatch(new AccessDeniedException('Access Denied.'), $logger);

        $this->assertProblemResponse(
            $event,
            Response::HTTP_FORBIDDEN,
            ['errors' => [ApiProblem::PREFIX.ApiProblem::RESTRICTED_ACCESS]]
        );
    }

    public function testUnexpectedValueExceptionIsConvertedToBadRequestProblem(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::never())->method('error');

        $event = $this->dispatch(new UnexpectedValueException('Invalid input'), $logger);

        $this->assertProblemResponse(
            $event,
            Response::HTTP_BAD_REQUEST,
            ['errors' => [ApiProblem::PREFIX.'Invalid input']]
        );
    }

    public function testApiProblemExceptionKeepsItsOriginalProblemAndHeaders(): void
    {
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::never())->method('error');
        $problem = new ApiProblem(Response::HTTP_CONFLICT, 'conflict', false);
        $problem->set('title', 'Conflict');
        $headers = [
            'Allow' => 'GET, POST',
            'WWW-Authenticate' => 'Bearer realm="api"',
            'Retry-After' => '120',
            'X-Error-Id' => 'error-123',
        ];

        $event = $this->dispatch(new ApiProblemException($problem, null, $headers), $logger);

        $this->assertProblemResponse($event, Response::HTTP_CONFLICT, $problem->toArray(), $headers);
    }

    public function testGenericExceptionHidesDetailsAndLogsErrorInProduction(): void
    {
        $message = 'Sensitive database details';
        $exception = new \RuntimeException($message);
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::once())
            ->method('error')
            ->with($message, $exception->getTrace());

        $event = $this->dispatch($exception, $logger, 'prod');

        $this->assertProblemResponse(
            $event,
            Response::HTTP_INTERNAL_SERVER_ERROR,
            ['errors' => [ApiProblem::PREFIX.ApiProblem::UNEXPECTED_ERROR]]
        );
        self::assertStringNotContainsString($message, (string) $event->getResponse()?->getContent());
    }

    /**
     * @dataProvider verboseEnvironmentProvider
     */
    public function testGenericExceptionExposesMessageAndLogsErrorInVerboseEnvironment(string $env): void
    {
        $message = 'Detailed development error';
        $exception = new \RuntimeException($message);
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::once())
            ->method('error')
            ->with($message, $exception->getTrace());

        $event = $this->dispatch($exception, $logger, $env);

        $this->assertProblemResponse(
            $event,
            Response::HTTP_INTERNAL_SERVER_ERROR,
            ['errors' => [$message]]
        );
    }

    public static function verboseEnvironmentProvider(): iterable
    {
        yield 'dev environment' => ['dev'];
        yield 'test environment' => ['test'];
    }

    private function dispatch(
        \Throwable $throwable,
        Logger $logger,
        string $env = 'prod'
    ): ExceptionEvent {
        $event = new ExceptionEvent(
            $this->createMock(HttpKernelInterface::class),
            Request::create('/api/resource'),
            HttpKernelInterface::MAIN_REQUEST,
            $throwable
        );

        (new ApiExceptionSubscriber($logger, $env))->onKernelException($event);

        return $event;
    }

    private function assertProblemResponse(
        ExceptionEvent $event,
        int $expectedStatus,
        array $expectedPayload,
        array $expectedHeaders = []
    ): void {
        self::assertTrue($event->hasResponse());
        $response = $event->getResponse();
        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame($expectedStatus, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        foreach ($expectedHeaders as $name => $value) {
            self::assertSame($value, $response->headers->get($name));
        }
        self::assertSame(
            $expectedPayload,
            json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR)
        );
        self::assertTrue($event->isPropagationStopped());
    }
}
