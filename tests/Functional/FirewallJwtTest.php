<?php

namespace EasyApiBundle\Tests\Functional;

use EasyApiBundle\Util\ApiProblem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class FirewallJwtTest extends JwtFunctionalTestCase
{
    public function testValidTokenAuthenticatesRequest(): void
    {
        $token = $this->createToken('admin', ['ROLE_ADMIN']);
        $request = $this->authorize(Request::create('/api/articles/search'), $token);

        $response = $this->handleRequest($request);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('[]', $response->getContent());
    }

    public function testMissingTokenIsRejected(): void
    {
        $response = $this->handleRequest('/api/articles/search');

        $this->assertProblem($response, Response::HTTP_UNAUTHORIZED, ApiProblem::JWT_NOT_FOUND);
    }

    public function testInvalidTokenIsRejected(): void
    {
        $request = $this->authorize(Request::create('/api/articles/search'), 'invalid.jwt.token');

        $response = $this->handleRequest($request);

        $this->assertProblem($response, Response::HTTP_UNAUTHORIZED, ApiProblem::JWT_INVALID);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $token = $this->createExpiredToken('admin', ['ROLE_ADMIN']);
        $request = $this->authorize(Request::create('/api/articles/search'), $token);

        $response = $this->handleRequest($request);

        $this->assertProblem($response, Response::HTTP_UNAUTHORIZED, ApiProblem::JWT_EXPIRED);
    }

    public function testInsufficientRoleIsRejected(): void
    {
        $token = $this->createToken();
        $request = $this->authorize(Request::create('/api/articles/search'), $token);

        $response = $this->handleRequest($request);

        $this->assertProblem($response, Response::HTTP_FORBIDDEN, ApiProblem::RESTRICTED_ACCESS);
    }

    private function assertProblem(Response $response, int $status, string $error): void
    {
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame(
            ['errors' => [ApiProblem::PREFIX.$error]],
            json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR)
        );
    }
}
