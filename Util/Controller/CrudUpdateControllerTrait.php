<?php

namespace EasyApiBundle\Util\Controller;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

trait CrudUpdateControllerTrait
{
    /** Update Entity. */
    #[OA\Parameter(
        name: 'data',
        in: 'query',
        description: 'Create data.',
        required: true,
        schema: new OA\Schema(ref: new Model(type: self::entityUpdateTypeClass))
    )]
    #[OA\Response(
        response: 200,
        description: 'Successful operation',
        content: new Model(type: self::entityClass, groups: self::serializationGroups)
    )]
    #[OA\Response(response: 404, description: 'Entity not found')]
    #[OA\Response(response: 405, description: 'Method not allowed')]
    #[Route(path: '/{id}', name: '_update', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function update(Request $request): Response
    {
        $this->checkUpdateRoles();

        return $this->doUpdateEntity($request, $this->getEntityOfRequest($request));
    }
}
