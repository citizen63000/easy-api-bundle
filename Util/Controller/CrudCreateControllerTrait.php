<?php

namespace EasyApiBundle\Util\Controller;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

trait CrudCreateControllerTrait
{
    /** Create entity. */
    #[OA\Parameter(
        name: 'data',
        in: 'query',
        description: 'Create data.',
        required: true,
        schema: new OA\Schema(ref: new Model(type: self::entityCreateTypeClass))
    )]
    #[OA\Response(
        response: 201,
        description: 'Successful operation',
        content: new Model(type: self::entityClass, groups: self::serializationGroups)
    )]
    #[OA\Response(response: 405, description: 'Method not allowed')]
    #[Route(name: '_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $this->checkCreateRoles();

        return $this->doCreateEntity($request);
    }
}
