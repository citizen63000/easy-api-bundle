<?php

namespace EasyApiBundle\Tests\Form\Type;

use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\Mapping as ORM;
use EasyApiBundle\Form\Model\FilterModel;
use EasyApiBundle\Form\Type\AbstractFilterType;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;

class AbstractFilterTypeBuildTest extends TestCase
{
    public function testBuildFormInitializesModelAndAddsPaginationFields(): void
    {
        $model = new FilterModel();
        $calls = [];
        $listeners = [];
        $builder = $this->createMock(FormBuilderInterface::class);
        $builder->method('getData')->willReturn($model);
        $builder->expects(self::exactly(2))
            ->method('addEventListener')
            ->willReturnCallback(static function (string $event, callable $listener) use (&$listeners, $builder): FormBuilderInterface {
                $listeners[] = $event;

                return $builder;
            });
        $builder->expects(self::exactly(3))
            ->method('add')
            ->willReturnCallback(static function (string $name, ?string $type = null, array $options = []) use (&$calls, $builder): FormBuilderInterface {
                $calls[] = [$name, $type, $options];

                return $builder;
            });
        $type = new BuildableFilterType();

        $type->buildForm($builder, [
            'entityClass' => FilterParentEntity::class,
            'fields' => [],
            'sortFields' => ['name'],
        ]);

        self::assertSame(FilterParentEntity::class, $model->getEntityClass());
        self::assertSame([], $model->getFields());
        self::assertSame(['name'], $model->getSortFields());
        self::assertSame([FormEvents::PRE_SUBMIT, FormEvents::POST_SUBMIT], $listeners);
        self::assertSame(['sort', 'page', 'limit'], array_column($calls, 0));
        self::assertSame(TextType::class, $calls[0][1]);
        self::assertSame(IntegerType::class, $calls[1][1]);
        self::assertSame(IntegerType::class, $calls[2][1]);
        self::assertInstanceOf(Length::class, $calls[0][2]['constraints']);
        self::assertSame(255, $calls[0][2]['constraints']->max);
        self::assertSame(7, $calls[1][2]['constraints']->max);
        self::assertSame(7, $calls[2][2]['constraints']->max);
    }

    public function testBuildFormAcceptsNullDataAndEntityClass(): void
    {
        $builder = $this->createMock(FormBuilderInterface::class);
        $builder->method('getData')->willReturn(null);
        $builder->expects(self::exactly(2))->method('addEventListener')->willReturnSelf();
        $builder->expects(self::exactly(3))->method('add')->willReturnSelf();
        $type = new BuildableFilterType();

        $type->buildForm($builder, ['entityClass' => null, 'fields' => [], 'sortFields' => []]);

        self::assertSame('filter', $type->getBlockPrefix());
    }

    public function testAddFilterFieldsSupportsNativeRelationAndFallbackFields(): void
    {
        $calls = [];
        $builder = $this->createMock(FormBuilderInterface::class);
        $builder->expects(self::exactly(16))
            ->method('add')
            ->willReturnCallback(static function (string $name, ?string $type = null, array $options = []) use (&$calls, $builder): FormBuilderInterface {
                $calls[] = [$name, $type, $options];

                return $builder;
            });
        $type = new BuildableFilterType();

        $type->addFields($builder, [
            'entityClass' => FilterParentEntity::class,
            'fields' => ['age', 'active', 'score', 'birthDate', 'createdAt', 'child', 'child.name', 'unknown', 'sort'],
            'sortFields' => [],
        ]);

        self::assertSame([
            'age', 'age__min', 'age__max',
            'active',
            'score', 'score__min', 'score__max',
            'birthDate', 'birthDate__min', 'birthDate__max',
            'createdAt', 'createdAt__min', 'createdAt__max',
            'child', 'child_name', 'unknown',
        ], array_column($calls, 0));
        self::assertSame(IntegerType::class, $calls[0][1]);
        self::assertSame(IntegerType::class, $calls[3][1]);
        self::assertInstanceOf(Choice::class, $calls[3][2]['constraints'][0]);
        self::assertSame(NumberType::class, $calls[4][1]);
        self::assertSame(DateType::class, $calls[7][1]);
        self::assertSame(DateTimeType::class, $calls[10][1]);
        self::assertSame(EntityType::class, $calls[13][1]);
        self::assertSame(FilterChildEntity::class, $calls[13][2]['class']);
        self::assertSame(TextType::class, $calls[14][1]);
        self::assertSame(TextType::class, $calls[15][1]);
    }

    public function testAddFilterFieldsRejectsUnknownNestedField(): void
    {
        $builder = $this->createMock(FormBuilderInterface::class);
        $type = new BuildableFilterType();

        $this->expectException(EntityNotFoundException::class);
        $this->expectExceptionMessage('Field unknown not found');

        $type->addFields($builder, [
            'entityClass' => FilterParentEntity::class,
            'fields' => ['child.unknown'],
            'sortFields' => [],
        ]);
    }

    public function testAddFilterFieldsRejectsUnknownRootRelation(): void
    {
        $builder = $this->createMock(FormBuilderInterface::class);
        $type = new BuildableFilterType();

        $this->expectException(EntityNotFoundException::class);
        $this->expectExceptionMessage('Field missing not found');

        $type->addFields($builder, [
            'entityClass' => FilterParentEntity::class,
            'fields' => ['missing.name'],
            'sortFields' => [],
        ]);
    }

    public function testAddFilterFieldsDoesNothingWithoutEntityClass(): void
    {
        $builder = $this->createMock(FormBuilderInterface::class);
        $builder->expects(self::never())->method('add');

        (new BuildableFilterType())->addFields($builder, [
            'entityClass' => null,
            'fields' => ['name'],
            'sortFields' => [],
        ]);
    }
}

class BuildableFilterType extends AbstractFilterType
{
    public function addFields(FormBuilderInterface $builder, array $options): void
    {
        $this->addFilterFields($builder, $options);
    }
}

class FilterChildEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    protected ?int $id = null;

    #[ORM\Column(type: 'string')]
    protected ?string $name = null;
}

class FilterParentEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    protected ?int $id = null;

    #[ORM\Column(type: 'integer')]
    protected ?int $age = null;

    #[ORM\Column(type: 'boolean')]
    protected bool $active = false;

    #[ORM\Column(type: 'float')]
    protected ?float $score = null;

    #[ORM\Column(type: 'date')]
    protected ?\DateTimeInterface $birthDate = null;

    #[ORM\Column(type: 'datetime')]
    protected ?\DateTimeInterface $createdAt = null;

    #[ORM\ManyToOne(targetEntity: FilterChildEntity::class)]
    protected ?FilterChildEntity $child = null;
}
