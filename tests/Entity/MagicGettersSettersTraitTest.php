<?php

namespace EasyApiBundle\Tests\Entity;

use EasyApiBundle\Entity\MagicGettersSettersTrait;
use PHPUnit\Framework\TestCase;

class MagicGettersSettersTraitTest extends TestCase
{
    public function testMagicGetterReturnsRequestedProperty(): void
    {
        $entity = new MagicEntity();

        self::assertSame('title initial', $entity->title);
        self::assertSame('literal initial', $entity->property);
    }

    public function testMagicSetterWritesRequestedProperty(): void
    {
        $entity = new MagicEntity();

        $entity->title = 'changed';

        self::assertSame('changed', $entity->title);
        self::assertSame('literal initial', $entity->property);
    }

    public function testMagicSetterDoesNotCreateDynamicProperty(): void
    {
        $entity = new MagicEntityWithoutLiteralProperty();

        $entity->title = 'changed';

        self::assertSame('changed', $entity->title);
        self::assertSame([], get_object_vars($entity));
    }
}

class MagicEntity
{
    use MagicGettersSettersTrait;

    protected string $property = 'literal initial';

    protected string $title = 'title initial';
}

class MagicEntityWithoutLiteralProperty
{
    use MagicGettersSettersTrait;

    protected string $title = 'initial';
}
