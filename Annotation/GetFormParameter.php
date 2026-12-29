<?php

namespace EasyApiBundle\Annotation;

#[\Attribute(\Attribute::TARGET_METHOD)]
class GetFormParameter
{
    public function __construct(public string $type)
    {
    }
}
