<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Validator\Filter;

use EasyApiBundle\Form\Model\FilterModel;
use EasyApiBundle\Validator\Filter\SortConstraint;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class SortConstraintValidatorTest extends TestCase
{
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        $this->validator = Validation::createValidator();
    }

    /**
     * @dataProvider validSortProvider
     */
    public function testAcceptsValidSort(?string $sort, array $sortFields): void
    {
        $violations = $this->validate($sort, $sortFields);

        self::assertCount(0, $violations);
    }

    public static function validSortProvider(): iterable
    {
        yield 'null sort' => [null, ['name']];
        yield 'empty sort' => ['', ['name']];
        yield 'single field' => ['name:asc', ['name']];
        yield 'case insensitive direction' => ['name:DESC', ['name']];
        yield 'multiple fields' => ['name:asc,creationDate:desc', ['name', 'creationDate']];
    }

    public function testAcceptsSubEntityFieldUsingUnderscoreNotation(): void
    {
        $violations = $this->validate('foo_bar:desc', ['foo.bar']);

        self::assertCount(0, $violations);
    }

    /**
     * @dataProvider malformedSortProvider
     */
    public function testRejectsMalformedSort(string $sort): void
    {
        $violations = $this->validate($sort, ['name', 'foo.bar']);

        $this->assertSingleViolation($violations, SortConstraint::malformedSort);
    }

    public static function malformedSortProvider(): iterable
    {
        yield 'missing direction' => ['name'];
        yield 'unknown direction' => ['name:ascending'];
        yield 'trailing comma' => ['name:asc,'];
        yield 'missing field' => [':asc'];
        yield 'empty item between commas' => ['name:asc,,foo_bar:desc'];
        yield 'dot instead of underscore' => ['foo.bar:asc'];
        yield 'whitespace after comma' => ['name:asc, foo_bar:desc'];
    }

    public function testRejectsFieldAbsentFromSortFields(): void
    {
        $violations = $this->validate('unknown:asc', ['name']);

        $this->assertSingleViolation($violations, 'sort.unknown.invalid');
    }

    public function testRejectsUnknownSubEntityFieldAndKeepsOriginalFieldNotationInMessage(): void
    {
        $violations = $this->validate('foo_bar:asc', ['name', 'other.field']);

        $this->assertSingleViolation($violations, 'sort.foo_bar.invalid');
    }

    private function validate(?string $sort, array $sortFields): ConstraintViolationListInterface
    {
        $filter = new FilterModel();
        $filter->setSort($sort);
        $filter->setSortFields($sortFields);

        return $this->validator->validate($filter, new SortConstraint());
    }

    private function assertSingleViolation(ConstraintViolationListInterface $violations, string $message): void
    {
        self::assertCount(1, $violations);
        $violation = $violations->get(0);
        self::assertSame('sort', $violation->getPropertyPath());
        self::assertSame($message, $violation->getMessage());
    }
}
