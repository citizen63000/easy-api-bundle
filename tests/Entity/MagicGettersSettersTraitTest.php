<?php

namespace EasyApiBundle\Tests\Entity;

use EasyApiBundle\Entity\MagicGettersSettersTrait;
use PHPUnit\Framework\TestCase;

class MagicGettersSettersTraitTest extends TestCase
{
    public function testMagicAccessorsReadAndWriteProperty(): void
    {
        $entity = new MagicEntity();

        self::assertSame('initial', $entity->property);
        $entity->property = 'changed';
        self::assertSame('changed', $entity->property);
    }
}

class MagicEntity
{
    use MagicGettersSettersTrait;

    protected string $property = 'initial';
}
