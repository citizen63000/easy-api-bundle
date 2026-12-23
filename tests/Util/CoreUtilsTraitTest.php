<?php

namespace EasyApiBundle\Tests\Util;

use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Persistence\ObjectRepository;
use EasyApiBundle\Util\CoreUtilsTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

class CoreUtilsTraitTest extends TestCase
{
    public function testDoctrineAccessorsDelegateToRegistry(): void
    {
        $entityManager = $this->createMock(ObjectManager::class);
        $repository = $this->createMock(ObjectRepository::class);
        $registry = $this->createMock(ManagerRegistry::class);
        $registry->expects(self::once())->method('getManager')->willReturn($entityManager);
        $registry->expects(self::once())->method('getRepository')->with('App\\Entity\\User')->willReturn($repository);

        $host = new CoreUtilsTraitHost($registry, new ContainerInterfaceMock(), []);

        self::assertSame($entityManager, $host->entityManager());
        self::assertSame($repository, $host->repository('App\\Entity\\User'));
    }

    public function testPersistAndRemoveFlushEntityManager(): void
    {
        $entity = new \stdClass();
        $entityManager = $this->createMock(ObjectManager::class);
        $entityManager->expects(self::once())->method('persist')->with($entity);
        $entityManager->expects(self::once())->method('remove')->with($entity);
        $entityManager->expects(self::exactly(2))->method('flush');
        $registry = $this->createMock(ManagerRegistry::class);
        $registry->expects(self::exactly(2))->method('getManager')->willReturn($entityManager);
        $host = new CoreUtilsTraitHost($registry, new ContainerInterfaceMock(), []);

        self::assertSame($entity, $host->persist($entity));
        $host->remove($entity);
    }

    public function testParameterAndCacheAccessors(): void
    {
        $cache = $this->createMock(AdapterInterface::class);
        $container = new ContainerInterfaceMock(['cache.app' => $cache]);
        $host = new CoreUtilsTraitHost(
            $this->createMock(ManagerRegistry::class),
            $container,
            ['easy_api.user_class' => 'App\\Entity\\User']
        );

        self::assertSame('App\\Entity\\User', $host->userClassname());
        self::assertSame($cache, $host->cache());
    }
}

class CoreUtilsTraitHost
{
    use CoreUtilsTrait;

    public function __construct(
        private ManagerRegistry $registry,
        private ContainerInterface $container,
        private array $parameters
    ) {
    }

    protected function getDoctrine(): ManagerRegistry
    {
        return $this->registry;
    }

    protected function getContainer(): ContainerInterface
    {
        return $this->container;
    }

    protected function getParameter(string $name): mixed
    {
        return $this->parameters[$name] ?? null;
    }

    public function entityManager(): ObjectManager
    {
        return $this->getEntityManager();
    }

    public function repository(string $class): ObjectRepository
    {
        return $this->getRepository($class);
    }

    public function persist(object $entity): object
    {
        return $this->persistAndFlush($entity);
    }

    public function remove(object $entity): void
    {
        $this->removeAndFlush($entity);
    }

    public function userClassname(): string
    {
        return $this->getUserClassname();
    }

    public function cache(): AdapterInterface
    {
        return $this->getCache();
    }
}

class ContainerInterfaceMock implements ContainerInterface
{
    public function __construct(private array $services = [])
    {
    }

    public function set(string $id, ?object $service): void
    {
        $this->services[$id] = $service;
    }

    public function get(string $id, int $invalidBehavior = self::EXCEPTION_ON_INVALID_REFERENCE): ?object
    {
        return $this->services[$id] ?? null;
    }

    public function has(string $id): bool
    {
        return isset($this->services[$id]);
    }

    public function initialized(string $id): bool
    {
        return isset($this->services[$id]);
    }

    public function getParameter(string $name): array|bool|string|int|float|\UnitEnum|null
    {
        return null;
    }

    public function hasParameter(string $name): bool
    {
        return false;
    }

    public function setParameter(string $name, array|bool|string|int|float|\UnitEnum|null $value): void
    {
    }
}
