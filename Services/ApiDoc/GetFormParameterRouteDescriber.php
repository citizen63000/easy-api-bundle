<?php

namespace EasyApiBundle\Services\ApiDoc;

use EasyApiBundle\Annotation\GetFormParameter;
use EasyApiBundle\Util\Entity\EntityConfigLoader;
use Nelmio\ApiDocBundle\RouteDescriber\RouteDescriberTrait;
use OpenApi\Annotations\OpenApi;
use OpenApi\Annotations\Operation;
use OpenApi\Annotations\Parameter;
use OpenApi\Annotations\Schema;
use OpenApi\Generator;
use Ramsey\Uuid\Uuid;
use ReflectionMethod;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormConfigBuilderInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Routing\Route;

class GetFormParameterRouteDescriber
{
    use RouteDescriberTrait;

    protected FormFactoryInterface $formFactory;

    protected const attributeClass = GetFormParameter::class;

    public function __construct(FormFactoryInterface $formFactory)
    {
        $this->formFactory = $formFactory;
    }

    public function describe(OpenApi $api, Route $route, ReflectionMethod $reflectionMethod): void
    {
        foreach ($reflectionMethod->getAttributes(static::attributeClass) as $attribute) {
            $this->addParameters($api, $route, $attribute->newInstance());
        }
    }

    private function addParameters(OpenApi $api, Route $route, GetFormParameter $attribute): void
    {
        $controllerName = $route->getDefault('_controller');
        $filterForm = $this->formFactory->create($attribute->type, null, static::getFormOptions($controllerName, $attribute));

        foreach ($this->getOperations($api, $route) as $operation) {
            $operation->parameters = (Generator::UNDEFINED == $operation->parameters) ? [] : $operation->parameters;
            foreach ($filterForm->all() as $field) {
                $operation->parameters[] = $this->createParameter($field, $operation);
            }
        }
    }

    protected function createParameter(FormInterface $field, Operation $operation, string $description = ''): Parameter
    {
        return new Parameter([
            'in' => 'query',
            'name' => $field->getName(),
            'parameter' => "{$operation->operationId}_{$field->getName()}",
            'required' => $field->getConfig()->getRequired(),
//            'schema' => new Schema(['type' => $this->convertFormTypeToParameterType($field->getConfig())]),
            'description' => $description,
        ]);
    }

    protected static function getFormOptions(string $controllerName, GetFormParameter $attribute): array
    {
        return [];
    }

    protected function convertFormTypeToParameterType(FormConfigBuilderInterface $config): string
    {
        $formType = $config->getType()->getInnerType();

        if ($formType instanceof IntegerType) {
            return 'integer';
        }

        if ($formType instanceof NumberType) {
            return 'number';
        }

        if ($formType instanceof CheckboxType) {
            return 'boolean';
        }

        if ($formType instanceof DateType) {
            return 'date';
        }

        if ($formType instanceof DateTimeType) {
            return 'dateTime';
        }

        if ($formType instanceof EntityType) {
            $classConfig = EntityConfigLoader::createEntityConfigFromEntityFullName($config->getOption('class'));
            foreach ($classConfig->getFields() as $field) {
                if ($field->isPrimary()) {
                    return $field->getType();
                }
            }
        }

        return 'string';
    }
}
