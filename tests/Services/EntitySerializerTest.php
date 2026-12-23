<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Services;

use EasyApiBundle\Services\EntitySerializer;
use EasyApiBundle\Tests\Fixtures\Entity\TestEntity;
use PHPUnit\Framework\TestCase;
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
        self::assertFalse($cache->getItem(EntitySerializer::getSerializerCacheName($entity))->isHit());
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
        $cacheItem = $cache->getItem(EntitySerializer::getSerializerCacheName($entity));
        self::assertTrue($cacheItem->isHit());
        self::assertSame($firstResult, $cacheItem->get());
    }

    public function testSerializeEntityWithForceCacheReloadReplacesCachedValue(): void
    {
        $entity = $this->createEntity(42);
        $context = ['groups' => ['abstract_base_entity']];
        $cache = new ArrayAdapter();
        $cacheKey = EntitySerializer::getSerializerCacheName($entity);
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

    public function testGetSerializerCacheNameContainsNormalizedClassAndEntityId(): void
    {
        $entity = $this->createEntity(42);

        self::assertSame(
            'easySerializerCache.EasyApiBundle_Tests_Fixtures_Entity_TestEntity.42',
            EntitySerializer::getSerializerCacheName($entity)
        );
    }

    public function testClearCacheDeletesOnlyTheEntityCacheItem(): void
    {
        $entity = $this->createEntity(42);
        $cache = new ArrayAdapter();
        $entityCacheKey = EntitySerializer::getSerializerCacheName($entity);
        $otherCacheKey = 'easySerializerCache.other';

        $entityItem = $cache->getItem($entityCacheKey);
        $entityItem->set('entity-content');
        self::assertTrue($cache->save($entityItem));
        $otherItem = $cache->getItem($otherCacheKey);
        $otherItem->set('other-content');
        self::assertTrue($cache->save($otherItem));

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(self::never())->method('serialize');
        $entitySerializer = new EntitySerializer($serializer, $cache);

        $entitySerializer->clearCache($entity);

        self::assertFalse($cache->getItem($entityCacheKey)->isHit());
        self::assertTrue($cache->getItem($otherCacheKey)->isHit());
        self::assertSame('other-content', $cache->getItem($otherCacheKey)->get());
    }

    private function createEntity(int $id): TestEntity
    {
        $entity = new TestEntity();
        $entity->setId($id);

        return $entity;
    }
}
