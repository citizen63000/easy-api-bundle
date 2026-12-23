<?php

namespace EasyApiBundle\Tests\Form\Type;

use EasyApiBundle\Form\Type\AbstractFilterType;
use EasyApiBundle\Validator\Filter\SortConstraint;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;

class AbstractFilterTypeTest extends TestCase
{
    /**
     * @dataProvider nativeTypeProvider
     */
    public function testConvertEntityNativeTypeToFormFieldMethod(string $type, string $expected): void
    {
        self::assertSame($expected, TestableFilterType::convert($type));
    }

    public static function nativeTypeProvider(): array
    {
        return [
            ['integer', 'addIntegerFilter'],
            ['bool', 'addBoolFilter'],
            ['boolean', 'addBoolFilter'],
            ['float', 'addNumberFilter'],
            ['date', 'addDateFilter'],
            ['datetime', 'addDateTimeFilter'],
            ['string', 'addTextFilter'],
            ['unknown', 'addTextFilter'],
        ];
    }

    public function testConfigureOptionsDefinesFilterDefaults(): void
    {
        $resolver = new OptionsResolver();
        $type = new TestableFilterType();
        $type->configureOptions($resolver);

        $options = $resolver->resolve([]);

        self::assertNull($options['entityClass']);
        self::assertSame([], $options['fields']);
        self::assertSame([], $options['sortFields']);
        self::assertInstanceOf(SortConstraint::class, $options['constraints']);
        self::assertFalse($options['csrf_protection']);
        self::assertSame('filter', $type->getBlockPrefix());
    }

    public function testAddIntegerFilterAddsValueAndIntervalFields(): void
    {
        $calls = [];
        $builder = $this->createMock(FormBuilderInterface::class);
        $builder->expects(self::exactly(3))
            ->method('add')
            ->willReturnCallback(function (string $name, ?string $type = null, array $options = []) use (&$calls, $builder) {
                $calls[] = [$name, $type, $options];

                return $builder;
            });

        $result = (new TestableFilterType())->addInteger($builder, 'age');

        self::assertSame($builder, $result);
        self::assertSame(['age', 'age__min', 'age__max'], array_column($calls, 0));
        foreach ($calls as $call) {
            self::assertSame(IntegerType::class, $call[1]);
            self::assertFalse($call[2]['required']);
        }
    }

    public function testAddTextFilterAddsLengthConstraint(): void
    {
        $calls = [];
        $builder = $this->createMock(FormBuilderInterface::class);
        $builder->expects(self::once())
            ->method('add')
            ->willReturnCallback(function (string $name, ?string $type = null, array $options = []) use (&$calls, $builder) {
                $calls[] = [$name, $type, $options];

                return $builder;
            });

        (new TestableFilterType())->addText($builder, 'name');

        self::assertSame('name', $calls[0][0]);
        self::assertSame(TextType::class, $calls[0][1]);
        self::assertFalse($calls[0][2]['required']);
        self::assertInstanceOf(Length::class, $calls[0][2]['constraints']);
        self::assertSame(255, $calls[0][2]['constraints']->max);
    }
}

class TestableFilterType extends AbstractFilterType
{
    public static function convert(string $type): string
    {
        return parent::convertEntityNativeTypeToFormFieldMethod($type);
    }

    public function addInteger(FormBuilderInterface $builder, string $name): FormBuilderInterface
    {
        return $this->addIntegerFilter($builder, $name);
    }

    public function addText(FormBuilderInterface $builder, string $name): FormBuilderInterface
    {
        return $this->addTextFilter($builder, $name);
    }
}
