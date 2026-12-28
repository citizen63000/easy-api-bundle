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
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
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
        $user->setUsername('john');
        $user->setEmail('john@example.com');
        $user->setCreatedAt(new \DateTimeImmutable('2024-01-01T00:00:00+00:00'));
        $user->setUpdatedAt(new \DateTimeImmutable('2024-01-02T00:00:00+00:00'));
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $tokenStorage = $this->createMock(TokenStorageInterface::class);
        $tokenStorage->method('getToken')->willReturn($token);
        $serializer = new Serializer(
            [new DateTimeNormalizer(), new ObjectNormalizer()],
            [new JsonEncoder()]
        );
        $entitySerializer = $this->createMock(EntitySerializer::class);
        $entitySerializer->expects(self::once())
            ->method('serializeEntity')
            ->with(
                self::identicalTo($user),
                [AbstractNormalizer::ATTRIBUTES => UserManagementController::serializationAttributes],
                JsonEncoder::FORMAT,
                false,
                false
            )
            ->willReturnCallback(static fn (object $entity, array $context, string $format): string => $serializer->serialize($entity, $format, $context));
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
        $data = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(7, $data['id']);
        self::assertSame('john', $data['username']);
        self::assertSame('john@example.com', $data['email']);
        self::assertEqualsCanonicalizing(UserManagementController::serializationAttributes, array_keys($data));
        self::assertArrayNotHasKey('attributes', $data);
    }
}
