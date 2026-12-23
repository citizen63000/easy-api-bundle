<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Form\Model;

use EasyApiBundle\Form\Model\FilterModel;
use EasyApiBundle\Tests\Fixtures\Entity\TestEntity;
use PHPUnit\Framework\TestCase;

final class FilterModelTest extends TestCase
{
    public function testDeclaredPropertiesHaveStableDefaults(): void
    {
        $model = new FilterModel();

        self::assertSame([], $model->getDefaultSort());
        self::assertSame([], $model->getFields());
        self::assertSame([], $model->getSortFields());
        self::assertNull($model->getEntityClass());
        self::assertNull($model->getSort());
        self::assertNull($model->getPage());
        self::assertNull($model->getLimit());
    }

    public function testDefaultSortCanBeResetToNull(): void
    {
        $model = new FilterModel();
        $model->setDefaultSort(null);

        self::assertNull($model->getDefaultSort());
    }

    public function testDeclaredAccessorsAndFirstResult(): void
    {
        $model = new FilterModel();
        $defaultSort = ['name' => 'ASC'];
        $fields = ['name', 'email'];
        $sortFields = ['name', 'createdAt'];

        $model->setDefaultSort($defaultSort);
        $model->setFields($fields);
        $model->setSortFields($sortFields);
        $model->setEntityClass(TestEntity::class);
        $model->setSort('name:desc');
        $model->setPage(3);
        $model->setLimit(25);

        self::assertSame($defaultSort, $model->getDefaultSort());
        self::assertSame($fields, $model->getFields());
        self::assertSame($sortFields, $model->getSortFields());
        self::assertSame(TestEntity::class, $model->getEntityClass());
        self::assertSame('name:desc', $model->getSort());
        self::assertSame(3, $model->getPage());
        self::assertSame(25, $model->getLimit());
        self::assertSame(50, $model->getFirstResult());

        $model->setSort(null);
        self::assertNull($model->getSort());
    }
}
