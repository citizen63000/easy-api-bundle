<?php

namespace EasyApiBundle\Tests\Controller;

use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectRepository;
use EasyApiBundle\Controller\AbstractApiController;
use EasyApiBundle\Services\EntitySerializer;
use EasyApiBundle\Tests\Fixtures\Entity\TestEntity;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\SerializerInterface;

class AbstractApiControllerTest extends TestCase
{
    public function testGetContainerUsesPsr11Contract(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $controller = new TestableApiController();
        $controller->setContainer($container);
        $returnType = (new \ReflectionMethod(AbstractApiController::class, 'getContainer'))->getReturnType();

        self::assertSame(ContainerInterface::class, (string) $returnType);
        self::assertSame($container, $controller->container());
    }

    public function testCreatePaginateResponseAddsPaginationAndExposedHeaders(): void
    {
        $results = [['id' => 1]];
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(self::once())
            ->method('serialize')
            ->with($results, 'json', [AbstractNormalizer::GROUPS => ['list']])
            ->willReturn('[{"id":1}]');
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())->method('get')->with('serializer')->willReturn($serializer);
        $controller = new TestableApiController();
        $controller->setContainer($container);

        $response = $controller->paginate($results, 42, ['list'], null, ['X-Custom' => 'value']);

        self::assertSame('[{"id":1}]', $response->getContent());
        self::assertSame('42', $response->headers->get('X-Total-Results'));
        self::assertSame('value', $response->headers->get('X-Custom'));
        self::assertSame(
            'X-Custom, X-Total-Results',
            $response->headers->get('Access-Control-Expose-Headers')
        );
    }

    public function testCreatePaginateResponsePrefersAttributesOverGroups(): void
    {
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(self::once())
            ->method('serialize')
            ->with([], 'json', [AbstractNormalizer::ATTRIBUTES => ['id']])
            ->willReturn('[]');
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->with('serializer')->willReturn($serializer);
        $controller = new TestableApiController();
        $controller->setContainer($container);

        $controller->paginate([], 0, ['ignored'], ['id']);
    }

    public function testRenderEntityResponseUsesEntitySerializerAndContext(): void
    {
        $entity = new TestEntity();
        $entity->setId(7);
        $entitySerializer = $this->createMock(EntitySerializer::class);
        $entitySerializer->expects(self::once())
            ->method('serializeEntity')
            ->with(
                $entity,
                [AbstractNormalizer::GROUPS => ['full'], 'custom' => 'value'],
                JsonEncoder::FORMAT,
                true,
                false
            )
            ->willReturn('{"id":7}');
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())
            ->method('get')
            ->with(EntitySerializer::class)
            ->willReturn($entitySerializer);
        $controller = new TestableApiController();
        $controller->setContainer($container);

        $response = $controller->renderEntity(
            $entity,
            ['full'],
            null,
            ['custom' => 'value'],
            Response::HTTP_CREATED,
            ['X-Test' => 'yes'],
            true
        );

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        self::assertSame('{"id":7}', $response->getContent());
        self::assertSame('yes', $response->headers->get('X-Test'));
    }

    public function testGetEntityOfRequestReturnsRepositoryEntity(): void
    {
        $entity = new TestEntity();
        $repository = $this->createMock(ObjectRepository::class);
        $repository->expects(self::once())->method('find')->with(12)->willReturn($entity);
        $registry = $this->createMock(ManagerRegistry::class);
        $registry->expects(self::once())
            ->method('getRepository')
            ->with(TestEntity::class)
            ->willReturn($repository);
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())->method('has')->with('doctrine')->willReturn(true);
        $container->expects(self::once())->method('get')->with('doctrine')->willReturn($registry);
        $controller = new TestableApiController();
        $controller->setContainer($container);
        $request = new Request(attributes: ['id' => 12]);

        self::assertSame($entity, $controller->entityOfRequest($request));
    }

    public function testGetEntityOfRequestThrowsNotFound(): void
    {
        $repository = $this->createMock(ObjectRepository::class);
        $repository->method('find')->willReturn(null);
        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getRepository')->willReturn($repository);
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->with('doctrine')->willReturn(true);
        $container->method('get')->with('doctrine')->willReturn($registry);
        $controller = new TestableApiController();
        $controller->setContainer($container);

        $this->expectException(NotFoundHttpException::class);

        $controller->entityOfRequest(new Request(attributes: ['id' => 99]));
    }

    public function testClearSerializerCachePropagatesInvalidationFailures(): void
    {
        $entity = new TestEntity();
        $entitySerializer = $this->createMock(EntitySerializer::class);
        $entitySerializer->expects(self::once())
            ->method('clearCache')
            ->with($entity)
            ->willThrowException(new \RuntimeException('Cache invalidation failed'));
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())
            ->method('get')
            ->with(EntitySerializer::class)
            ->willReturn($entitySerializer);
        $controller = new class () extends TestableApiController {
            public const bool useSerializerCache = true;

            public function clearCache(TestEntity $entity): void
            {
                $this->clearSerializerCache($entity);
            }
        };
        $controller->setContainer($container);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cache invalidation failed');
        $controller->clearCache($entity);
    }

    public function testSubscribedServicesIncludeBundleServices(): void
    {
        $services = TestableApiController::getSubscribedServices();

        self::assertArrayHasKey('doctrine', $services);
        self::assertArrayHasKey(EntitySerializer::class, $services);
        self::assertSame(EntitySerializer::class, $services[EntitySerializer::class]);
    }
}

class TestableApiController extends AbstractApiController
{
    public const ?string entityClass = TestEntity::class;

    public function paginate(
        array $results,
        int $nbResults,
        ?array $groups = null,
        ?array $attributes = null,
        array $headers = []
    ): Response {
        return $this->createPaginateResponse($results, $nbResults, $groups, $attributes, $headers);
    }

    public function renderEntity(
        mixed $entity,
        ?array $groups = null,
        ?array $attributes = null,
        ?array $context = null,
        int $status = 200,
        array $headers = [],
        bool $useCache = false
    ): Response {
        return $this->renderEntityResponse($entity, $groups, $attributes, $context, $status, $headers, $useCache);
    }

    public function entityOfRequest(Request $request): ?object
    {
        return $this->getEntityOfRequest($request);
    }

    public function container(): ContainerInterface
    {
        return $this->getContainer();
    }
}
