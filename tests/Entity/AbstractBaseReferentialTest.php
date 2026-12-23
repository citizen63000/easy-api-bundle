<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Entity;

use EasyApiBundle\Tests\Fixtures\Entity\TestReferential;
use PHPUnit\Framework\TestCase;

final class AbstractBaseReferentialTest extends TestCase
{
    public function testAccessorsAndStringConversion(): void
    {
        $referential = new TestReferential();
        $referential->setId(7);
        $referential->setCode('country_fr');
        $referential->setName('France');
        $referential->setRank(10);

        self::assertSame(7, $referential->getId());
        self::assertSame('country_fr', $referential->getCode());
        self::assertSame('France', $referential->getName());
        self::assertSame(10, $referential->getRank());
        self::assertSame('France', (string) $referential);
    }

    public function testAccessorsAcceptNullAfterInitialization(): void
    {
        $referential = new TestReferential();
        $referential->setId(null);
        $referential->setCode(null);
        $referential->setName(null);
        $referential->setRank(null);

        self::assertNull($referential->getId());
        self::assertNull($referential->getCode());
        self::assertNull($referential->getName());
        self::assertNull($referential->getRank());
    }
}
