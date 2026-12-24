<?php

namespace EasyApiBundle\Tests\Controller\User;

use EasyApiBundle\Controller\User\UserManagementController;
use EasyApiBundle\Entity\User\AbstractUser;
use EasyApiBundle\Services\EntitySerializer;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes\Response as ResponseAttribute;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

class UserManagementControllerTest extends TestCase
{
    public function testOpenApiResponseAttributesUseUserModel(): void
    {
        $method = new \ReflectionMethod(UserManagementController::class, 'getMe');
        $responses = array_map(
            static fn (\ReflectionAttribute $attribute): ResponseAttribute => $attribute->newInstance(),
            $method->getAttributes(ResponseAttribute::class)
        );

        self::assertCount(3, $responses);
        self::assertSame([200, 404, 405], array_map(
            static fn (ResponseAttribute $response): int => $response->response,
            $responses
        ));
        $models = array_values(array_filter(
            $responses[0]->attachables,
            static fn (object $attachable): bool => $attachable instanceof Model
        ));
        self::assertCount(1, $models);
        self::assertSame(AbstractUser::class, $models[0]->type);
    }

    public function testRouteAttributeCanBeInstantiated(): void
    {
        $method = new \ReflectionMethod(UserManagementController::class, 'getMe');
        $route = $method->getAttributes(Route::class)[0]->newInstance();

        self::assertSame('/me', $route->path);
        self::assertSame(['GET'], $route->methods);
    }

    public function testGetMeReturnsSerializedAuthenticatedUser(): void
    {
        $user = new TestUser();
        $user->setId(7);
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $tokenStorage = $this->createMock(TokenStorageInterface::class);
        $tokenStorage->method('getToken')->willReturn($token);
        $entitySerializer = $this->createMock(EntitySerializer::class);
        $entitySerializer->expects(self::once())
            ->method('serializeEntity')
            ->willReturn('{"id":7}');
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->with('security.token_storage')->willReturn(true);
        $container->method('get')->willReturnCallback(static fn (string $id): mixed => match ($id) {
            'security.token_storage' => $tokenStorage,
            EntitySerializer::class => $entitySerializer,
        });
        $controller = new UserManagementController();
        $controller->setContainer($container);

        $response = $controller->getMe();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"id":7}', $response->getContent());
    }
}
