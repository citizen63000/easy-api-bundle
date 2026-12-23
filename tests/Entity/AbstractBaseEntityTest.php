<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Entity;

use DateTimeImmutable;
use DateTimeInterface;
use EasyApiBundle\Tests\Fixtures\Entity\TestEntity;
use PHPUnit\Framework\TestCase;

final class AbstractBaseEntityTest extends TestCase
{
    public function testAccessorsAcceptValuesAndNull(): void
    {
        $entity = new TestEntity();

        self::assertNull($entity->getId());
        self::assertNull($entity->getCreatedAt());
        self::assertNull($entity->getUpdatedAt());

        $createdAt = new DateTimeImmutable('2024-01-02 03:04:05');
        $updatedAt = new DateTimeImmutable('2024-02-03 04:05:06');

        $entity->setId(42);
        $entity->setCreatedAt($createdAt);
        $entity->setUpdatedAt($updatedAt);

        self::assertSame(42, $entity->getId());
        self::assertSame($createdAt, $entity->getCreatedAt());
        self::assertSame($updatedAt, $entity->getUpdatedAt());

        $entity->setId(null);
        $entity->setCreatedAt(null);
        $entity->setUpdatedAt(null);

        self::assertNull($entity->getId());
        self::assertNull($entity->getCreatedAt());
        self::assertNull($entity->getUpdatedAt());
    }

    public function testCloneResetsIdAndRefreshesTimestamps(): void
    {
        $entity = new TestEntity();
        $createdAt = new DateTimeImmutable('2020-01-01 00:00:00');
        $updatedAt = new DateTimeImmutable('2020-01-02 00:00:00');
        $entity->setId(42);
        $entity->setCreatedAt($createdAt);
        $entity->setUpdatedAt($updatedAt);

        $beforeClone = time();
        $clone = clone $entity;
        $afterClone = time();

        self::assertNotSame($entity, $clone);
        self::assertNull($clone->getId());
        self::assertInstanceOf(DateTimeInterface::class, $clone->getCreatedAt());
        self::assertInstanceOf(DateTimeInterface::class, $clone->getUpdatedAt());
        self::assertGreaterThanOrEqual($beforeClone, $clone->getCreatedAt()->getTimestamp());
        self::assertLessThanOrEqual($afterClone, $clone->getCreatedAt()->getTimestamp());
        self::assertGreaterThanOrEqual($beforeClone, $clone->getUpdatedAt()->getTimestamp());
        self::assertLessThanOrEqual($afterClone, $clone->getUpdatedAt()->getTimestamp());
        self::assertNotSame($createdAt, $clone->getCreatedAt());
        self::assertNotSame($updatedAt, $clone->getUpdatedAt());

        self::assertSame(42, $entity->getId());
        self::assertSame($createdAt, $entity->getCreatedAt());
        self::assertSame($updatedAt, $entity->getUpdatedAt());
    }
}
