<?php

namespace EasyApiBundle\Tests\Services\User;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use EasyApiBundle\Services\User\UsernameEmailProvider;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\User\UserInterface;

class UsernameEmailProviderTest extends TestCase
{
    public function testFindUserSearchesLowercaseEmailAndUsername(): void
    {
        $user = new TestUser();
        $query = $this->createMock(Query::class);
        $query->expects(self::once())->method('getSingleResult')->willReturn($user);
        $qb = $this->createQueryBuilder($query);
        $provider = $this->createProvider($qb);

        self::assertSame($user, $provider->find('ALICE@EXAMPLE.COM'));
        $where = (string) $qb->getDQLPart('where');
        self::assertStringContainsString('LOWER(u.email) = \'alice@example.com\'', $where);
        self::assertStringContainsString('LOWER(u.username) = \'alice@example.com\'', $where);
    }

    /**
     * @dataProvider notFoundExceptionProvider
     */
    public function testFindUserReturnsNullWhenQueryFails(string $exceptionClass): void
    {
        $query = $this->createMock(Query::class);
        $query->method('getSingleResult')->willThrowException(new $exceptionClass());
        $provider = $this->createProvider($this->createQueryBuilder($query));

        self::assertNull($provider->find('missing'));
    }

    public static function notFoundExceptionProvider(): array
    {
        return [[NoResultException::class], [NonUniqueResultException::class]];
    }

    private function createQueryBuilder(Query $query): QueryBuilder
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getExpressionBuilder')->willReturn(new \Doctrine\ORM\Query\Expr());
        $qb = $this->getMockBuilder(QueryBuilder::class)
            ->setConstructorArgs([$entityManager])
            ->onlyMethods(['getQuery'])
            ->getMock();
        $qb->method('getQuery')->willReturn($query);

        return $qb;
    }

    private function createProvider(QueryBuilder $qb): TestableUsernameEmailProvider
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(self::once())->method('createQueryBuilder')->with('u')->willReturn($qb);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->with(TestUser::class)->willReturn($repository);

        return new TestableUsernameEmailProvider($entityManager, TestUser::class);
    }
}

class TestableUsernameEmailProvider extends UsernameEmailProvider
{
    public function find(string $username): ?UserInterface
    {
        return $this->findUser($username);
    }
}
