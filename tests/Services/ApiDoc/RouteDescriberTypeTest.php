<?php

namespace EasyApiBundle\Tests\Services\ApiDoc;

use Doctrine\ORM\Mapping as ORM;
use EasyApiBundle\Services\ApiDoc\GetFormFilterParameterRouteDescriber;
use EasyApiBundle\Services\ApiDoc\GetFormParameterRouteDescriber;
use OpenApi\Annotations\Operation;
use OpenApi\Annotations\Parameter;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormConfigBuilderInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\ResolvedFormTypeInterface;

class RouteDescriberTypeTest extends TestCase
{
    /**
     * @dataProvider nativeTypeProvider
     */
    public function testConvertNativeType(object $innerType, string $expected): void
    {
        $describer = new TestableGetFormParameterRouteDescriber($this->createMock(FormFactoryInterface::class));

        self::assertSame($expected, $describer->convert($this->createConfig($innerType)));
    }

    public static function nativeTypeProvider(): array
    {
        return [
            [new IntegerType(), 'integer'],
            [new NumberType(), 'number'],
            [new CheckboxType(), 'boolean'],
            [new DateType(), 'string'],
            [new DateTimeType(), 'string'],
            [new TextType(), 'string'],
        ];
    }

    public function testConvertEntityTypeUsesPrimaryFieldType(): void
    {
        $describer = new TestableGetFormParameterRouteDescriber($this->createMock(FormFactoryInterface::class));
        $config = $this->createConfig($this->createMock(EntityType::class), ['class' => DescriberEntity::class]);

        self::assertSame('integer', $describer->convert($config));
    }

    /**
     * @dataProvider dateDescriptionProvider
     */
    public function testFilterParameterDescriptions(object $innerType, string $fieldName, string $expected, string $expectedFormat): void
    {
        $describer = new TestableGetFormFilterParameterRouteDescriber($this->createMock(FormFactoryInterface::class));
        $field = $this->createMock(FormInterface::class);
        $field->method('getName')->willReturn($fieldName);
        $field->method('getConfig')->willReturn($this->createConfig($innerType));

        $parameter = $describer->parameter($field, new \OpenApi\Annotations\Get([]));

        self::assertSame($expected, $parameter->description);
        self::assertSame('string', $parameter->schema->type);
        self::assertSame($expectedFormat, $parameter->schema->format);
    }

    public static function dateDescriptionProvider(): array
    {
        return [
            [new DateType(), 'date', 'yyyy-mm-dd', 'date'],
            [new DateTimeType(), 'createdAt', 'yyyy-mm-dd h:i:s', 'date-time'],
        ];
    }

    private function createConfig(object $innerType, array $options = []): FormConfigBuilderInterface
    {
        $type = $this->createMock(ResolvedFormTypeInterface::class);
        $type->method('getInnerType')->willReturn($innerType);
        $config = $this->createMock(FormConfigBuilderInterface::class);
        $config->method('getType')->willReturn($type);
        $config->method('getOption')->willReturnCallback(
            static fn (string $name): mixed => $options[$name] ?? null
        );
        $config->method('getRequired')->willReturn(true);

        return $config;
    }
}

class TestableGetFormParameterRouteDescriber extends GetFormParameterRouteDescriber
{
    public function convert(FormConfigBuilderInterface $config): string
    {
        return $this->convertFormTypeToParameterType($config);
    }
}

class TestableGetFormFilterParameterRouteDescriber extends GetFormFilterParameterRouteDescriber
{
    public function parameter(FormInterface $field, Operation $operation): Parameter
    {
        return $this->createParameter($field, $operation);
    }
}

class DescriberEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    protected ?int $id = null;
}
