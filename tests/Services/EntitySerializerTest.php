<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Services;

use EasyApiBundle\Services\EntitySerializer;
use EasyApiBundle\Tests\Fixtures\Entity\TestEntity;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Serializer\SerializerInterface;

class EntitySerializerTest extends TestCase
{
    public function testSerializeEntityWithoutCacheDelegatesDirectlyToSerializer(): void
    {
        $entity = $this->createEntity(42);
        $context = ['groups' => ['abstract_base_entity']];
        $cache = new ArrayAdapter();
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(self::once())
            ->method('serialize')
            ->with($entity, 'json', $context)
            ->willReturn('{"id":42}');
        $entitySerializer = new EntitySerializer($serializer, $cache);

        $result = $entitySerializer->serializeEntity($entity, $context);

        self::assertSame('{"id":42}', $result);
        self::assertFalse($cache->getItem(EntitySerializer::getSerializerCacheNameForContext($entity, $context))->isHit());
    }

    public function testSerializeEntityStoresCacheMissAndReusesCacheHit(): void
    {
        $entity = $this->createEntity(42);
        $context = ['groups' => ['abstract_base_entity_full']];
        $cache = new ArrayAdapter();
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(self::once())
            ->method('serialize')
            ->with($entity, 'json', $context)
            ->willReturn('{"id":42,"cached":true}');
        $entitySerializer = new EntitySerializer($serializer, $cache);

        $firstResult = $entitySerializer->serializeEntity($entity, $context, 'json', true);
        $secondResult = $entitySerializer->serializeEntity($entity, $context, 'json', true);

        self::assertSame('{"id":42,"cached":true}', $firstResult);
        self::assertSame($firstResult, $secondResult);
        $cacheItem = $cache->getItem(EntitySerializer::getSerializerCacheNameForContext($entity, $context));
        self::assertTrue($cacheItem->isHit());
        self::assertSame($firstResult, $cacheItem->get());
    }

    public function testSerializeEntityWithForceCacheReloadReplacesCachedValue(): void
    {
        $entity = $this->createEntity(42);
        $context = ['groups' => ['abstract_base_entity']];
        $cache = new ArrayAdapter();
        $cacheKey = EntitySerializer::getSerializerCacheNameForContext($entity, $context);
        $staleItem = $cache->getItem($cacheKey);
        $staleItem->set('stale-content');
        self::assertTrue($cache->save($staleItem));

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(self::once())
            ->method('serialize')
            ->with($entity, 'json', $context)
            ->willReturn('fresh-content');
        $entitySerializer = new EntitySerializer($serializer, $cache);

        $result = $entitySerializer->serializeEntity($entity, $context, 'json', true, true);

        self::assertSame('fresh-content', $result);
        self::assertSame('fresh-content', $cache->getItem($cacheKey)->get());
    }

    public function testContextCacheNameIsAlwaysHashed(): void
    {
        $entity = $this->createEntity(42);
        $prefix = 'easySerializerCache.EasyApiBundle_Tests_Fixtures_Entity_TestEntity.42.';
        $contextKey = EntitySerializer::getSerializerCacheNameForContext($entity, []);

        self::assertStringStartsWith($prefix, $contextKey);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', substr($contextKey, strlen($prefix)));
        self::assertSame($contextKey, EntitySerializer::getSerializerCacheNameForContext($entity, [], 'json'));
    }

    public function testClearCacheDeletesAllVariantsOfTargetEntityOnly(): void
    {
        $entity = $this->createEntity(42);
        $otherEntity = $this->createEntity(420);
        $cache = new ArrayAdapter();
        $fullJsonKey = EntitySerializer::getSerializerCacheNameForContext($entity, ['groups' => ['full']], 'json');
        $fullXmlKey = EntitySerializer::getSerializerCacheNameForContext($entity, ['groups' => ['full']], 'xml');
        $lightJsonKey = EntitySerializer::getSerializerCacheNameForContext($entity, ['groups' => ['light']], 'json');
        $otherEntityKey = EntitySerializer::getSerializerCacheNameForContext($otherEntity, ['groups' => ['full']], 'json');
        $unrelatedCacheKey = 'unrelated';

        foreach ([$fullJsonKey, $fullXmlKey, $lightJsonKey, $otherEntityKey, $unrelatedCacheKey] as $key) {
            $item = $cache->getItem($key);
            $item->set($key);
            self::assertTrue($cache->save($item));
        }

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(self::never())->method('serialize');
        $entitySerializer = new EntitySerializer($serializer, $cache);

        $entitySerializer->clearCache($entity);

        foreach ([$fullJsonKey, $fullXmlKey, $lightJsonKey] as $key) {
            self::assertFalse($cache->getItem($key)->isHit());
        }
        self::assertTrue($cache->getItem($otherEntityKey)->isHit());
        self::assertSame($otherEntityKey, $cache->getItem($otherEntityKey)->get());
        self::assertTrue($cache->getItem($unrelatedCacheKey)->isHit());
        self::assertSame($unrelatedCacheKey, $cache->getItem($unrelatedCacheKey)->get());
    }

    public function testClearCacheRequiresPrefixClearingSupport(): void
    {
        $cache = $this->createMock(CacheItemPoolInterface::class);
        $cache->expects(self::never())->method('deleteItem');
        $cache->expects(self::never())->method('clear');
        $entitySerializer = new EntitySerializer($this->createMock(SerializerInterface::class), $cache);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Prefix cache invalidation requires a Symfony Cache AdapterInterface pool.');
        $entitySerializer->clearCache($this->createEntity(42));
    }

    public function testClearCacheThrowsWhenAdapterRejectsInvalidation(): void
    {
        $entity = $this->createEntity(42);
        $prefix = 'easySerializerCache.EasyApiBundle_Tests_Fixtures_Entity_TestEntity.42.';
        $cache = $this->createMock(AdapterInterface::class);
        $cache->expects(self::once())->method('clear')->with($prefix)->willReturn(false);
        $entitySerializer = new EntitySerializer($this->createMock(SerializerInterface::class), $cache);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(sprintf('Failed to clear serialization cache entries with prefix "%s".', $prefix));
        $entitySerializer->clearCache($entity);
    }

    public function testClearAllCachesThrowsWhenAdapterRejectsInvalidation(): void
    {
        $cache = $this->createMock(AdapterInterface::class);
        $cache->expects(self::once())->method('clear')->with('easySerializerCache.')->willReturn(false);
        $entitySerializer = new EntitySerializer($this->createMock(SerializerInterface::class), $cache);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to clear serialization cache entries with prefix "easySerializerCache.".');
        $entitySerializer->clearAllCaches();
    }

    public function testClearAllCachesOnlyInvalidatesBundleEntries(): void
    {
        $entity = $this->createEntity(42);
        $cache = new ArrayAdapter();
        $bundleKey = EntitySerializer::getSerializerCacheNameForContext($entity, []);
        $unrelatedCacheKey = 'unrelated';

        foreach ([$bundleKey, $unrelatedCacheKey] as $key) {
            $item = $cache->getItem($key);
            $item->set($key);
            self::assertTrue($cache->save($item));
        }

        $entitySerializer = new EntitySerializer($this->createMock(SerializerInterface::class), $cache);
        $entitySerializer->clearAllCaches();

        self::assertFalse($cache->getItem($bundleKey)->isHit());
        self::assertTrue($cache->getItem($unrelatedCacheKey)->isHit());
    }

    public function testSerializeEntitySeparatesCacheByContext(): void
    {
        $entity = $this->createEntity(42);
        $fullContext = ['groups' => ['full']];
        $lightContext = ['groups' => ['light']];
        $cache = new ArrayAdapter();
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(self::exactly(2))
            ->method('serialize')
            ->willReturnCallback(
                static fn (mixed $entity, string $format, array $context): string => json_encode($context, JSON_THROW_ON_ERROR)
            );
        $entitySerializer = new EntitySerializer($serializer, $cache);

        $fullResult = $entitySerializer->serializeEntity($entity, $fullContext, 'json', true);
        $lightResult = $entitySerializer->serializeEntity($entity, $lightContext, 'json', true);
        $fullResultAgain = $entitySerializer->serializeEntity($entity, $fullContext, 'json', true);

        self::assertSame('{"groups":["full"]}', $fullResult);
        self::assertSame('{"groups":["light"]}', $lightResult);
        self::assertSame($fullResult, $fullResultAgain);
    }

    public function testSerializeEntitySeparatesCacheByFormat(): void
    {
        $entity = $this->createEntity(42);
        $context = ['groups' => ['full']];
        $cache = new ArrayAdapter();
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(self::exactly(2))
            ->method('serialize')
            ->willReturnArgument(1);
        $entitySerializer = new EntitySerializer($serializer, $cache);

        self::assertSame('json', $entitySerializer->serializeEntity($entity, $context, 'json', true));
        self::assertSame('xml', $entitySerializer->serializeEntity($entity, $context, 'xml', true));
        self::assertSame('json', $entitySerializer->serializeEntity($entity, $context, 'json', true));
    }

    public function testCacheKeyCanonicalizesAssociativeContextOrder(): void
    {
        $entity = $this->createEntity(42);
        $firstContext = ['groups' => ['full'], 'attributes' => ['id', 'createdAt']];
        $secondContext = ['attributes' => ['id', 'createdAt'], 'groups' => ['full']];

        self::assertSame(
            EntitySerializer::getSerializerCacheNameForContext($entity, $firstContext),
            EntitySerializer::getSerializerCacheNameForContext($entity, $secondContext)
        );
    }

    public function testUnsupportedContextBypassesCache(): void
    {
        $entity = $this->createEntity(42);
        $context = ['callback' => static fn (): string => 'value'];
        $cache = new ArrayAdapter();
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(self::exactly(2))
            ->method('serialize')
            ->willReturnOnConsecutiveCalls('first', 'second');
        $entitySerializer = new EntitySerializer($serializer, $cache);

        self::assertSame('first', $entitySerializer->serializeEntity($entity, $context, 'json', true));
        self::assertSame('second', $entitySerializer->serializeEntity($entity, $context, 'json', true));
    }

    public function testForceCacheReloadPreservesOtherContextVariants(): void
    {
        $entity = $this->createEntity(42);
        $fullContext = ['groups' => ['full']];
        $lightContext = ['groups' => ['light']];
        $cache = new ArrayAdapter();
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(self::exactly(3))
            ->method('serialize')
            ->willReturnCallback(
                static fn (mixed $entity, string $format, array $context): string => json_encode($context, JSON_THROW_ON_ERROR)
            );
        $entitySerializer = new EntitySerializer($serializer, $cache);

        $fullResult = $entitySerializer->serializeEntity($entity, $fullContext, 'json', true);
        $lightResult = $entitySerializer->serializeEntity($entity, $lightContext, 'json', true);
        $reloadedFullResult = $entitySerializer->serializeEntity($entity, $fullContext, 'json', true, true);
        $lightResultAgain = $entitySerializer->serializeEntity($entity, $lightContext, 'json', true);

        self::assertSame($fullResult, $reloadedFullResult);
        self::assertSame($lightResult, $lightResultAgain);
    }

    private function createEntity(int $id): TestEntity
    {
        $entity = new TestEntity();
        $entity->setId($id);

        return $entity;
    }
}
