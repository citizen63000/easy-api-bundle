<?php

namespace EasyApiBundle\Util\Controller;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

trait CrudCloneControllerTrait
{
    /** Clone entity. */
    #[OA\Response(
        response: 201,
        description: 'Successful operation',
        content: new Model(type: self::entityClass, groups: self::serializationGroups)
    )]
    #[OA\Response(response: 404, description: 'Entity not found')]
    #[OA\Response(response: 405, description: 'Method not allowed')]
    #[Route(path: '/clone/{id}', name: '_clone', methods: ['POST'])]
    public function clone(Request $request): Response
    {
        $this->checkCloneRoles();

        return $this->doCloneEntity($this->getEntityOfRequest($request));
    }
}
