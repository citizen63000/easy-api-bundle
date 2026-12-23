<?php

namespace EasyApiBundle\Tests\Util;

use EasyApiBundle\Exception\ApiProblemException;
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
}

class TestableRepository extends AbstractRepository
{
    public static function pagination(?int $page, ?int $limit): array
    {
        return parent::validatePagination($page, $limit);
    }
}
