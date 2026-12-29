<?php

namespace EasyApiBundle\Tests\Services;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use EasyApiBundle\Form\Model\FilterModel;
use EasyApiBundle\Services\ListFilter;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormConfigBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\ResolvedFormTypeInterface;

class ListFilterTest extends TestCase
{
    private ?string $resultDql = null;
    private array $resultPagination = [];
    private ?string $countDql = null;
    private array $countPagination = [];

    protected function setUp(): void
    {
        $this->resultDql = null;
        $this->resultPagination = [];
        $this->countDql = null;
        $this->countPagination = [];
    }

    public function testFilterAppliesTextIntervalAndDefaultFilters(): void
    {
        $model = new TestFilterModel();
        $model->name = 'john';
        $model->age__min = 18;
        $model->age__max = 65;
        $model->active = 1;
        $model->ignored = null;
        $qb = $this->createQueryBuilder();
        $filter = $this->createListFilter($qb);
        $form = $this->createForm($model, [
            'name' => new TextType(),
            'age__min' => new IntegerType(),
            'age__max' => new IntegerType(),
            'active' => new IntegerType(),
            'ignored' => new TextType(),
        ]);

        $result = $filter->filter($form, 'App\Entity\TestEntity');

        self::assertSame([['id' => 1]], $result->getResults());
        self::assertSame(42, $result->getNbResults());
        self::assertStringContainsString('e.name LIKE :e_name', $this->resultDql);
        self::assertStringContainsString('e.age >= :e_gte_age__min', $this->resultDql);
        self::assertStringContainsString('e.age <= :e_lte_age__max', $this->resultDql);
        self::assertStringContainsString('e.active = :e_active', $this->resultDql);
        $this->assertParameter($qb, 'e_name', '%john%');
        $this->assertParameter($qb, 'e_gte_age__min', 18);
        $this->assertParameter($qb, 'e_lte_age__max', 65);
        $this->assertParameter($qb, 'e_active', 1);
        self::assertTrue($qb->getDQLPart('distinct'));
        self::assertSame([0, null], $this->resultPagination);
    }

    public function testFilterUsesCustomApplyMethod(): void
    {
        $model = new TestFilterModel();
        $model->name = 'john';
        $qb = $this->createQueryBuilder();
        $filter = $this->createListFilter($qb, CustomApplyListFilter::class);

        $filter->filter($this->createForm($model, ['name' => new TextType()]), 'App\Entity\TestEntity');

        self::assertSame([[$qb, 'john']], $filter->customCalls);
        self::assertNull($qb->getParameter('e_name'));
    }

    public function testFilterJoinsLinkedEntityAndReusesJoinForSort(): void
    {
        $model = new TestFilterModel();
        $model->child_name = 'john';
        $model->setSort('child_name:asc');
        $qb = $this->createQueryBuilder();
        $filter = $this->createListFilter($qb);

        $filter->filter($this->createForm($model, ['child_name' => new TextType(), 'sort' => new TextType()]), 'App\Entity\TestEntity');

        self::assertSame(1, substr_count($this->resultDql, 'INNER JOIN e.child e_child'));
        self::assertStringContainsString('e_child.name LIKE :e_child_name', $this->resultDql);
        self::assertStringContainsString('ORDER BY e_child.name asc', $this->resultDql);
        $this->assertParameter($qb, 'e_child_name', '%john%');
    }

    public function testFilterSupportsMultipleJoinsAndDefaultSort(): void
    {
        $model = new TestFilterModel();
        $model->child_parent_name = 'john';
        $model->setDefaultSort(['name' => 'DESC']);
        $qb = $this->createQueryBuilder();
        $filter = $this->createListFilter($qb);

        $filter->filter($this->createForm($model, ['child_parent_name' => new TextType()]), 'App\Entity\TestEntity');

        self::assertStringContainsString('INNER JOIN e.child e_child', $this->resultDql);
        self::assertStringContainsString('INNER JOIN e_child.parent e_child_parent', $this->resultDql);
        self::assertStringContainsString('e_child_parent.name LIKE :e_child_parent_name', $this->resultDql);
        self::assertStringContainsString('ORDER BY e.name DESC', $this->resultDql);
        $this->assertParameter($qb, 'e_child_parent_name', '%john%');
    }

    public function testFilterAppliesEntityTypeFilter(): void
    {
        $child = new \stdClass();
        $model = new TestFilterModel();
        $model->child = $child;
        $qb = $this->createQueryBuilder();
        $filter = $this->createListFilter($qb);

        $filter->filter($this->createForm($model, ['child' => $this->createMock(EntityType::class)]), 'App\Entity\TestEntity');

        self::assertStringContainsString('INNER JOIN e.child e_child', $this->resultDql);
        self::assertStringContainsString('e_child = :e_child', $this->resultDql);
        $this->assertParameter($qb, 'e_child', $child);
    }

    /**
     * @dataProvider paginationProvider
     */
    public function testFilterPaginatesResults(?int $page, ?int $limit, array $expectedPagination): void
    {
        $model = new TestFilterModel();
        $model->setPage($page);
        $model->setLimit($limit);
        $qb = $this->createQueryBuilder();
        $filter = $this->createListFilter($qb);

        $result = $filter->filter($this->createForm($model, []), 'App\Entity\TestEntity');

        self::assertSame($expectedPagination, $this->resultPagination);
        self::assertSame(42, $result->getNbResults());
        self::assertSame([$qb, $page, $limit], $filter->countArguments);
        self::assertSame([0, 1], $this->countPagination);
        self::assertStringContainsString('COUNT(1)', $this->countDql);
    }

    public static function paginationProvider(): array
    {
        return [
            'page and limit' => [2, 5, [5, 5]],
            'limit only' => [null, 5, [0, 5]],
            'page only uses default limit' => [3, null, [20, 10]],
        ];
    }

    public function testQueryBuilderCanAvoidDistinct(): void
    {
        $qb = $this->createQueryBuilder();
        $filter = $this->createListFilter($qb, NonDistinctListFilter::class);

        $result = $filter->queryBuilder('App\Entity\TestEntity', new TestFilterModel());

        self::assertSame($qb, $result);
        self::assertFalse($qb->getDQLPart('distinct'));
    }

    private function createQueryBuilder(): QueryBuilder
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getExpressionBuilder')->willReturn(new \Doctrine\ORM\Query\Expr());
        $qb = $this->getMockBuilder(QueryBuilder::class)
            ->setConstructorArgs([$entityManager])
            ->onlyMethods(['getQuery'])
            ->getMock();
        $qb->select('e')->from('App\Entity\TestEntity', 'e');
        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturnCallback(function () use ($qb): array {
            $this->resultDql = $qb->getDQL();
            $this->resultPagination = [$qb->getFirstResult(), $qb->getMaxResults()];

            return [['id' => 1]];
        });
        $query->method('getSingleScalarResult')->willReturnCallback(function () use ($qb): string {
            $this->countDql = $qb->getDQL();
            $this->countPagination = [$qb->getFirstResult(), $qb->getMaxResults()];

            return '42';
        });
        $qb->method('getQuery')->willReturn($query);

        return $qb;
    }

    private function createListFilter(QueryBuilder $qb, string $class = TestableListFilter::class): TestableListFilter
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(self::once())->method('createQueryBuilder')->with('e')->willReturn($qb);
        $registry = $this->createMock(Registry::class);
        $registry->method('getRepository')->with('App\Entity\TestEntity')->willReturn($repository);
        $container = new ServiceLocator([
            'doctrine' => static fn (): mixed => $registry,
        ]);

        return new $class($container);
    }

    private function createForm(FilterModel $model, array $fields): FormInterface
    {
        $children = [];
        foreach ($fields as $name => $innerType) {
            $type = $this->createMock(ResolvedFormTypeInterface::class);
            $type->method('getInnerType')->willReturn($innerType);
            $config = $this->createMock(FormConfigBuilderInterface::class);
            $config->method('getType')->willReturn($type);
            $child = $this->createMock(FormInterface::class);
            $child->method('getConfig')->willReturn($config);
            $children[$name] = $child;
        }
        $form = $this->createMock(FormInterface::class);
        $form->method('getData')->willReturn($model);
        $form->method('all')->willReturn($children);

        return $form;
    }

    private function assertParameter(QueryBuilder $qb, string $name, mixed $expected): void
    {
        $parameter = $qb->getParameter($name);
        self::assertNotNull($parameter, $name);
        self::assertSame($expected, $parameter->getValue(), $name);
    }
}

class TestFilterModel extends FilterModel
{
    public mixed $name = null;
    public mixed $age__min = null;
    public mixed $age__max = null;
    public mixed $active = null;
    public mixed $ignored = null;
    public mixed $child_name = null;
    public mixed $child_parent_name = null;
    public mixed $child = null;
}

class TestableListFilter extends ListFilter
{
    public array $countArguments = [];

    public function queryBuilder(string $entityClass, FilterModel $model): QueryBuilder
    {
        return $this->getFilterQueryBuilder($entityClass, $model);
    }

    protected function countResults(QueryBuilder $qb, ?int $page = null, ?int $limit = null): int
    {
        $this->countArguments = func_get_args();

        return parent::countResults($qb, $page, $limit);
    }
}

class CustomApplyListFilter extends TestableListFilter
{
    public array $customCalls = [];

    protected function applyName(QueryBuilder $qb, mixed $value): void
    {
        $this->customCalls[] = [$qb, $value];
    }
}

class NonDistinctListFilter extends TestableListFilter
{
    public const bool useDistinct = false;
}
