<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Form\Model;

use EasyApiBundle\Form\Model\FilterModel;
use EasyApiBundle\Tests\Fixtures\Entity\TestEntity;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PropertyAccess\PropertyAccess;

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

    public function testConstructorResetsDeclaredSortAndPageFilters(): void
    {
        $model = new FilterModel();
        $model->setSort('name:asc');
        $model->setPage(4);

        $model->__construct(['sort', 'page']);

        self::assertNull($model->getSort());
        self::assertNull($model->getPage());
    }

    public function testMagicAccessorsHandleDeclaredAndUnknownProperties(): void
    {
        $model = new FilterModel();

        $model->sort = 'name:asc';
        $model->page = 2;

        self::assertSame('name:asc', $model->sort);
        self::assertSame(2, $model->page);
        self::assertSame('name:asc', $model->getSort());
        self::assertSame(2, $model->getPage());
        self::assertNull($model->unknownProperty);
    }

    public function testPropertyAccessorReadsAndWritesGenericFilters(): void
    {
        $model = new FilterModel(['name']);
        $accessor = PropertyAccess::createPropertyAccessor();

        self::assertTrue($accessor->isReadable($model, 'name'));
        self::assertNull($accessor->getValue($model, 'name'));

        $accessor->setValue($model, 'name', 'Alice');
        $accessor->setValue($model, 'age__max', 42);

        self::assertSame('Alice', $accessor->getValue($model, 'name'));
        self::assertSame(42, $model->age__max);
        self::assertTrue($accessor->isReadable($model, 'custom_field'));
        self::assertNull($accessor->getValue($model, 'custom_field'));
    }

    public function testGenericFiltersAreNotDynamicProperties(): void
    {
        $model = new FilterModel(['name']);
        $model->age__max = 42;

        self::assertFalse(property_exists($model, 'name'));
        self::assertFalse(property_exists($model, 'age__max'));
        self::assertNull($model->name);
        self::assertSame(42, $model->age__max);
    }

    public function testFirstResultIsZeroOnFirstPage(): void
    {
        $model = new FilterModel();
        $model->setPage(1);
        $model->setLimit(25);

        self::assertSame(0, $model->getFirstResult());
    }

    public function testNullPageAndLimitDoNotOverwriteConfiguredValues(): void
    {
        $model = new FilterModel();
        $model->setPage(2);
        $model->setLimit(25);

        $model->setPage(null);
        $model->setLimit(null);

        self::assertSame(2, $model->getPage());
        self::assertSame(25, $model->getLimit());
    }
}
