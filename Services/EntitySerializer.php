<?php

namespace EasyApiBundle\Services;

use EasyApiBundle\Entity\AbstractBaseEntity;
use Psr\Cache\InvalidArgumentException;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\Cache\CacheItem;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\SerializerInterface;

class EntitySerializer
{
    protected const string CACHE_NAME_PREFIX = 'easySerializerCache.';
    protected SerializerInterface $serializer;
    protected CacheItemPoolInterface $cache;

    public function __construct(SerializerInterface $serializer, CacheItemPoolInterface $cache)
    {
        $this->serializer = $serializer;
        $this->cache = $cache;
    }

    public function serializeEntity(AbstractBaseEntity $entity, array $context, string $format = JsonEncoder::FORMAT, bool $useCache = false, bool $forceCacheReload = false): string
    {
        try {
            if ($useCache) {
                $cachedContent = $this->cache->getItem(static::getSerializerCacheNameForContext($entity, $context, $format));
                if (!$cachedContent->isHit() || $forceCacheReload) {
                    $serializedEntity = $this->initCache($entity, $context, $format, $cachedContent);
                } else {
                    $serializedEntity = $cachedContent->get();
                }
            } else {
                $serializedEntity = $this->serializer->serialize($entity, $format, $context);
            }
        } catch (\Exception | InvalidArgumentException $e) {
            $serializedEntity = $this->serializer->serialize($entity, $format, $context);
        }

        return $serializedEntity;
    }

    private static function getEntityCachePrefix(AbstractBaseEntity $entity): string
    {
        return self::CACHE_NAME_PREFIX.str_replace(['\\', 'Proxies___CG___'], ['_', ''], get_class($entity)).".{$entity->getId()}.";
    }

    /**
     * @throws \InvalidArgumentException When the context contains unsupported values.
     */
    public static function getSerializerCacheNameForContext(
        AbstractBaseEntity $entity,
        array $context,
        string $format = JsonEncoder::FORMAT
    ): string {
        return self::getEntityCachePrefix($entity).hash(
            'sha256',
            serialize([$format, self::normalizeCacheContext($context)])
        );
    }

    private static function normalizeCacheContext(mixed $value): mixed
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::normalizeCacheContext($item);
            }
            if (!array_is_list($value)) {
                ksort($value);
            }

            return $value;
        }

        if (null === $value || is_scalar($value)) {
            return $value;
        }

        throw new \InvalidArgumentException('The serialization cache context must contain only scalar and array values.');
    }

    /**
     * @throws InvalidArgumentException
     */
    public function initCache(AbstractBaseEntity $entity, array $context, string $format = JsonEncoder::FORMAT, ?CacheItem $item = null): string
    {
        $item = $item ?? $this->cache->getItem(static::getSerializerCacheNameForContext($entity, $context, $format));
        $serializedEntity = $this->serializer->serialize($entity, $format, $context);
        $item->set($serializedEntity);
        $this->cache->save($item);

        return $serializedEntity;
    }

    /**
     * Delete every context/format variant for this entity.
     *
     * @throws InvalidArgumentException
     * @throws \RuntimeException When the cache adapter rejects the invalidation.
     */
    public function clearCache(AbstractBaseEntity $entity): void
    {
        $this->clearPrefix(self::getEntityCachePrefix($entity));
    }

    /**
     * @throws \RuntimeException When the cache adapter rejects the invalidation.
     */
    public function clearAllCaches(): void
    {
        $this->clearPrefix(self::CACHE_NAME_PREFIX);
    }

    private function clearPrefix(string $prefix): void
    {
        if (!$this->getAdapter()->clear($prefix)) {
            throw new \RuntimeException(sprintf('Failed to clear serialization cache entries with prefix "%s".', $prefix));
        }
    }

    private function getAdapter(): AdapterInterface
    {
        if (!$this->cache instanceof AdapterInterface) {
            throw new \LogicException('Prefix cache invalidation requires a Symfony Cache AdapterInterface pool.');
        }

        return $this->cache;
    }
}
