<?php

namespace EasyApiBundle\Annotation;

#[\Attribute(\Attribute::TARGET_METHOD)]
class GetFormFilterParameter extends GetFormParameter
{
    public function __construct(
        string $type,
        public string $entityClass,
        public array $fields,
        public array $sortFields,
    ) {
        parent::__construct($type);
    }
}
