<?php

namespace EasyApiBundle\Tests\Controller\User;

use EasyApiBundle\Controller\User\UserManagementController;
use EasyApiBundle\Entity\User\AbstractUser;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes\Response as ResponseAttribute;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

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
}
