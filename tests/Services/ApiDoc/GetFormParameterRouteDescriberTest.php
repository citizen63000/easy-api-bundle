<?php

namespace EasyApiBundle\Tests\Services\ApiDoc;

use EasyApiBundle\Annotation\GetFormFilterParameter;
use EasyApiBundle\Annotation\GetFormParameter;
use EasyApiBundle\Services\ApiDoc\GetFormFilterParameterRouteDescriber;
use EasyApiBundle\Services\ApiDoc\GetFormParameterRouteDescriber;
use Nelmio\ApiDocBundle\OpenApiPhp\Util;
use OpenApi\Annotations\OpenApi;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormConfigBuilderInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\ResolvedFormTypeInterface;
use Symfony\Component\Routing\Route;

class GetFormParameterRouteDescriberTest extends TestCase
{
    public function testDescribeReadsAttributeAndAddsParameters(): void
    {
        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->expects(self::once())
            ->method('create')
            ->with('App\Form\MyFormType', null, [])
            ->willReturn($this->createForm('name'));
        $describer = new GetFormParameterRouteDescriber($formFactory);
        $api = new OpenApi([]);

        $describer->describe($api, $this->createRoute(), new \ReflectionMethod(GetFormParameterFixture::class, 'list'));

        $parameters = Util::getPath($api, '/my-entity')->get->parameters;
        self::assertCount(1, $parameters);
        self::assertSame('name', $parameters[0]->name);
        self::assertSame('query', $parameters[0]->in);
        self::assertTrue($parameters[0]->required);
        self::assertSame('string', $parameters[0]->schema->type);
    }

    public function testFilterDescribeUsesAttributeOptions(): void
    {
        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->expects(self::once())
            ->method('create')
            ->with('App\Form\MyFilterType', null, [
                'entityClass' => 'App\Entity\MyEntity',
                'fields' => ['name'],
                'sortFields' => ['name'],
            ])
            ->willReturn($this->createForm('sort'));
        $describer = new GetFormFilterParameterRouteDescriber($formFactory);
        $api = new OpenApi([]);

        $describer->describe($api, $this->createRoute(), new \ReflectionMethod(GetFormParameterFixture::class, 'filtered'));

        $parameters = Util::getPath($api, '/my-entity')->get->parameters;
        self::assertCount(1, $parameters);
        self::assertSame('sort', $parameters[0]->name);
        self::assertSame('field1:asc,field2:desc', $parameters[0]->description);
    }

    private function createRoute(): Route
    {
        return new Route(
            path: '/my-entity',
            defaults: ['_controller' => 'App\Controller\MyEntityController::list'],
            methods: ['GET']
        );
    }

    private function createForm(string $fieldName): FormInterface
    {
        $type = $this->createMock(ResolvedFormTypeInterface::class);
        $type->method('getInnerType')->willReturn(new TextType());
        $config = $this->createMock(FormConfigBuilderInterface::class);
        $config->method('getType')->willReturn($type);
        $config->method('getRequired')->willReturn(true);
        $field = $this->createMock(FormInterface::class);
        $field->method('getName')->willReturn($fieldName);
        $field->method('getConfig')->willReturn($config);
        $form = $this->createMock(FormInterface::class);
        $form->method('all')->willReturn([$field]);

        return $form;
    }
}

class GetFormParameterFixture
{
    #[GetFormParameter(type: 'App\Form\MyFormType')]
    public function list(): void
    {
    }

    #[GetFormFilterParameter(
        type: 'App\Form\MyFilterType',
        entityClass: 'App\Entity\MyEntity',
        fields: ['name'],
        sortFields: ['name']
    )]
    public function filtered(): void
    {
    }
}
