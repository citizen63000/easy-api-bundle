<?php

namespace EasyApiBundle\Tests\Functional;

use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\User\InMemoryUser;

abstract class JwtFunctionalTestCase extends FunctionalTestCase
{
    protected function getKernelEnvironment(): string
    {
        return 'jwt';
    }

    protected function createToken(string $username = 'user', array $roles = ['ROLE_USER']): string
    {
        return $this->jwtManager()->create(new InMemoryUser($username, 'unused', $roles));
    }

    protected function createExpiredToken(string $username = 'user', array $roles = ['ROLE_USER']): string
    {
        return $this->jwtManager()->createFromPayload(
            new InMemoryUser($username, 'unused', $roles),
            ['iat' => time() - 120, 'exp' => time() - 60]
        );
    }

    protected function authorize(Request $request, string $token): Request
    {
        $request->headers->set('Authorization', 'Bearer '.$token);

        return $request;
    }

    private function jwtManager(): JWTTokenManagerInterface
    {
        $manager = $this->container->get('lexik_jwt_authentication.jwt_manager');
        self::assertInstanceOf(JWTTokenManagerInterface::class, $manager);

        return $manager;
    }
}
