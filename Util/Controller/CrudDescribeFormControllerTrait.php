<?php

namespace EasyApiBundle\Util\Controller;

use EasyApiBundle\Util\Forms\SerializedForm;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

trait CrudDescribeFormControllerTrait
{
    /** Describe fields of form. */
    #[OA\Response(
        response: 200,
        description: 'Successful operation',
        content: new Model(type: SerializedForm::class, groups: ['public'])
    )]
    #[OA\Response(response: 404, description: 'Entity not found')]
    #[OA\Response(response: 405, description: 'Method not allowed')]
    #[Route(path: '/describeForm', name: '_describe_form', methods: ['GET'])]
    public function describeForm(Request $request): Response
    {
        return $this->doGetDescribeForm($request);
    }
}
