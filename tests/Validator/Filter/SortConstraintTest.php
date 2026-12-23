<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Validator\Filter;

use EasyApiBundle\Validator\Filter\SortConstraint;
use EasyApiBundle\Validator\Filter\SortConstraintValidator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraint;

final class SortConstraintTest extends TestCase
{
    public function testDefaultConfiguration(): void
    {
        $constraint = new SortConstraint();

        self::assertSame([], $constraint->getFields());
        self::assertSame(Constraint::CLASS_CONSTRAINT, $constraint->getTargets());
        self::assertSame(SortConstraintValidator::class, $constraint->validatedBy());
    }

    public function testFieldsOptionIsExposedByConstraint(): void
    {
        $fields = ['name', 'foo.bar'];
        $constraint = new SortConstraint(['fields' => $fields]);

        self::assertSame($fields, $constraint->getFields());
        self::assertSame('sort.malformed', SortConstraint::malformedSort);
        self::assertSame('sort.%s.invalid', SortConstraint::invalidFieldSort);
    }
}
