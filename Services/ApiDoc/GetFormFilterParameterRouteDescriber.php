<?php

namespace EasyApiBundle\Services\ApiDoc;

use EasyApiBundle\Annotation\GetFormFilterParameter;
use EasyApiBundle\Annotation\GetFormParameter;
use OpenApi\Annotations\Operation;
use OpenApi\Annotations\Parameter;
use Symfony\Component\Form\FormInterface;

class GetFormFilterParameterRouteDescriber extends GetFormParameterRouteDescriber
{
    protected const attributeClass = GetFormFilterParameter::class;

    protected static function getFormOptions(string $controllerName, GetFormParameter $attribute): array
    {
        return ['entityClass' => $attribute->entityClass, 'fields' => $attribute->fields, 'sortFields' => $attribute->sortFields];
    }

    protected function createParameter(FormInterface $field, Operation $operation, string $description = ''): Parameter
    {
        $format = $this->convertFormTypeToParameterFormat($field->getConfig());

        if ('sort' === $field->getName()) {
            $description = 'field1:asc,field2:desc';
        } elseif ('date-time' === $format) {
            $description = 'yyyy-mm-dd h:i:s';
        } elseif ('date' === $format) {
            $description = 'yyyy-mm-dd';
        }

        return parent::createParameter($field, $operation, $description);
    }
}
