<?php

namespace EasyApiBundle\Tests\Util;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ObjectRepository;
use EasyApiBundle\Exception\ApiProblemException;
use EasyApiBundle\Form\Model\FilterModel;
use EasyApiBundle\Util\AbstractRepository;
use EasyApiBundle\Util\ApiProblem;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

class AbstractRepositoryTest extends TestCase
{
    public function testValidatePaginationUsesDefaults(): void
    {
        self::assertSame([0, 15], TestableRepository::pagination(null, null));
        self::assertSame([15, 15], TestableRepository::pagination(2, null));
        self::assertSame([40, 20], TestableRepository::pagination(3, 20));
    }

    /**
     * @dataProvider invalidPageProvider
     */
    public function testValidatePaginationRejectsInvalidPage(int $page): void
    {
        try {
            TestableRepository::pagination($page, 10);
            self::fail('An ApiProblemException was expected.');
        } catch (ApiProblemException $exception) {
            self::assertSame(Response::HTTP_BAD_REQUEST, $exception->getStatusCode());
            self::assertSame(
                ['core.error.'.ApiProblem::PAGINATION_INCORRECT_PAGE_VALUE],
                $exception->getApiProblem()->getErrors()
            );
        }
    }

    public static function invalidPageProvider(): array
    {
        return [[0], [-1]];
    }

    public function testValidatePaginationRejectsInvalidLimit(): void
    {
        $this->expectException(ApiProblemException::class);

        TestableRepository::pagination(1, 0);
    }

    public function testValidateSortReturnsNullWithoutSort(): void
    {
        self::assertNull(TestableRepository::validateSort(['name'], null));
    }

    public function testValidateSortReturnsOrderedFields(): void
    {
        self::assertSame(
            ['name' => 'asc', 'email' => 'DESC'],
            TestableRepository::validateSort(['name', 'email'], 'name:asc,email:DESC')
        );
    }

    public function testValidateSortRejectsUnknownField(): void
    {
        try {
            TestableRepository::validateSort(['name'], 'email:asc');
            self::fail('An ApiProblemException was expected.');
        } catch (ApiProblemException $exception) {
            self::assertSame(
                ['core.error.'.ApiProblem::RESULT_ORDER_INCORRECT],
                $exception->getApiProblem()->getErrors()
            );
        }
    }

    public function testValidateSortRejectsMalformedSort(): void
    {
        try {
            TestableRepository::validateSort(['name'], 'name');
            self::fail('An ApiProblemException was expected.');
        } catch (ApiProblemException $exception) {
            self::assertSame(
                ['core.error.'.ApiProblem::RESULT_SORT_MALFORMED],
                $exception->getApiProblem()->getErrors()
            );
        }
    }
    public function testFilterUsesProvidedQueryBuilder(): void
    {
        $model = new FilterModel();
        $model->setPage(2);
        $model->setLimit(5);
        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn(['result']);
        $qb = $this->createMock(QueryBuilder::class);
        $qb->expects(self::once())->method('setMaxResults')->with(5);
        $qb->expects(self::once())->method('setFirstResult')->with(5);
        $qb->method('getQuery')->willReturn($query);
        $repository = new TestableRepository();

        self::assertSame(['result'], $repository->filter($model, false, $qb));
    }

    public function testFilterCreatesQueryBuilderWhenMissing(): void
    {
        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn(['result']);
        $qb = $this->createMock(QueryBuilder::class);
        $qb->expects(self::once())->method('setMaxResults')->with(10);
        $qb->expects(self::once())->method('setFirstResult')->with(0);
        $qb->method('getQuery')->willReturn($query);
        $repository = $this->getMockBuilder(TestableRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['createQueryBuilder'])
            ->getMock();
        $repository->expects(self::once())->method('createQueryBuilder')->with('q')->willReturn($qb);

        self::assertSame(['result'], $repository->filter(new FilterModel()));
    }

    public function testPersistAndFlushDelegatesToEntityManager(): void
    {
        $entity = new \stdClass();
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('persist')->with($entity);
        $entityManager->expects(self::once())->method('flush');
        $repository = new TestableRepository();
        $repository->setEntityManager($entityManager);

        self::assertSame($entity, $repository->persistEntity($entity));
    }

    public function testGetRepositoryDelegatesToEntityManager(): void
    {
        $doctrineRepository = $this->createMock(ObjectRepository::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('getRepository')->with('App\Entity\TestEntity')->willReturn($doctrineRepository);
        $repository = new TestableRepository();
        $repository->setEntityManager($entityManager);

        self::assertSame($doctrineRepository, $repository->repository('App\Entity\TestEntity'));
    }
}

class TestableRepository extends AbstractRepository
{
    public function __construct()
    {
    }

    public static function pagination(?int $page, ?int $limit): array
    {
        return parent::validatePagination($page, $limit);
    }

    public function persistEntity(object $entity): object
    {
        return $this->persistAndFlush($entity);
    }

    public function setEntityManager(EntityManagerInterface $entityManager): void
    {
        $this->_em = $entityManager;
    }

    public function repository(string $class): ObjectRepository
    {
        return $this->getRepository($class);
    }
}
