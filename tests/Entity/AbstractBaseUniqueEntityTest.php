<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Entity;

use EasyApiBundle\Tests\Fixtures\Entity\TestUniqueEntity;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class AbstractBaseUniqueEntityTest extends TestCase
{
    public function testConstructorGeneratesUuidVersion4(): void
    {
        $entity = new TestUniqueEntity();
        $uuid = $entity->getUuid();

        self::assertInstanceOf(UuidInterface::class, $uuid);
        self::assertSame(4, $uuid->getFields()->getVersion());
        self::assertTrue(Uuid::isValid($uuid->toString()));
    }

    public function testUuidAccessorsAcceptAnUuidAndNull(): void
    {
        $entity = new TestUniqueEntity();
        $uuid = Uuid::uuid4();

        $entity->setUuid($uuid);
        self::assertSame($uuid, $entity->getUuid());

        $entity->setUuid(null);
        self::assertNull($entity->getUuid());
    }

    public function testCloneRegeneratesUuidVersion4(): void
    {
        $entity = new TestUniqueEntity();
        $entity->setId(42);
        $originalUuid = $entity->getUuid();

        self::assertInstanceOf(UuidInterface::class, $originalUuid);

        $clone = clone $entity;
        $clonedUuid = $clone->getUuid();

        self::assertInstanceOf(UuidInterface::class, $clonedUuid);
        self::assertNotSame($originalUuid, $clonedUuid);
        self::assertNotSame($originalUuid->toString(), $clonedUuid->toString());
        self::assertSame(4, $clonedUuid->getFields()->getVersion());
        self::assertNull($clone->getId());
        self::assertSame($originalUuid, $entity->getUuid());
        self::assertSame(42, $entity->getId());
    }
}
