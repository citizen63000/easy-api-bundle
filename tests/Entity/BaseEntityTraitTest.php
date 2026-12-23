<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Entity;

use DateTimeImmutable;
use EasyApiBundle\Entity\BaseEntityTrait;
use PHPUnit\Framework\TestCase;

final class BaseEntityTraitTest extends TestCase
{
    public function testAccessorsOnLocalHost(): void
    {
        $host = new BaseEntityTraitHost();
        $createdAt = new DateTimeImmutable('2024-03-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2024-03-02 11:00:00');

        $host->setId(15);
        $host->setCreatedAt($createdAt);
        $host->setUpdatedAt($updatedAt);

        self::assertSame(15, $host->getId());
        self::assertSame($createdAt, $host->getCreatedAt());
        self::assertSame($updatedAt, $host->getUpdatedAt());
    }
}

final class BaseEntityTraitHost
{
    use BaseEntityTrait;
}
