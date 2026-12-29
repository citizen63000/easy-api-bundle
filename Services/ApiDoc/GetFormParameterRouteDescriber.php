<?php

namespace EasyApiBundle\Services\ApiDoc;

use EasyApiBundle\Annotation\GetFormParameter;
use EasyApiCore\Util\Entity\EntityConfigLoader;
use Nelmio\ApiDocBundle\RouteDescriber\RouteDescriberTrait;
use OpenApi\Annotations\OpenApi;
use OpenApi\Context;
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
        $config = $field->getConfig();
        $context = new Context(['nested' => $operation], $operation->_context);
        $schema = [
            '_context' => $context,
            'type' => $this->convertFormTypeToParameterType($config),
        ];
        $format = $this->convertFormTypeToParameterFormat($config);
        if (null !== $format) {
            $schema['format'] = $format;
        }

        return new Parameter([
            '_context' => $context,
            'in' => 'query',
            'name' => $field->getName(),
            'parameter' => "{$operation->operationId}_{$field->getName()}",
            'required' => $config->getRequired(),
            'schema' => new Schema($schema),
            'description' => $description,
        ]);
    }

    protected static function getFormOptions(string $controllerName, GetFormParameter $attribute): array
    {
        return [];
    }

    protected function convertFormTypeToParameterFormat(FormConfigBuilderInterface $config): ?string
    {
        $formType = $config->getType()->getInnerType();

        if ($formType instanceof DateTimeType) {
            return 'date-time';
        }

        if ($formType instanceof DateType) {
            return 'date';
        }

        return null;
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

        if ($formType instanceof DateType || $formType instanceof DateTimeType) {
            return 'string';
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
