<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Exception;

use EasyApiBundle\Exception\ApiProblemException;
use EasyApiBundle\Util\ApiProblem;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ApiProblemExceptionTest extends TestCase
{
    public function testItExposesApiProblemAndHttpExceptionData(): void
    {
        $problem = new ApiProblem(422, 'invalid.input', false);
        $previous = new \RuntimeException('Previous error');
        $headers = ['X-Error-Id' => 'error-123'];

        $exception = new ApiProblemException($problem, $previous, $headers, 123);

        self::assertInstanceOf(HttpException::class, $exception);
        self::assertSame($problem, $exception->getApiProblem());
        self::assertSame(422, $exception->getStatusCode());
        self::assertSame('API Problem', $exception->getMessage());
        self::assertSame($previous, $exception->getPrevious());
        self::assertSame($headers, $exception->getHeaders());
        self::assertSame(123, $exception->getCode());
    }

    public function testConstructorDefaults(): void
    {
        $problem = new ApiProblem(400, 'bad.request');

        $exception = new ApiProblemException($problem);

        self::assertSame($problem, $exception->getApiProblem());
        self::assertSame(400, $exception->getStatusCode());
        self::assertNull($exception->getPrevious());
        self::assertSame([], $exception->getHeaders());
        self::assertSame(0, $exception->getCode());
    }
}
