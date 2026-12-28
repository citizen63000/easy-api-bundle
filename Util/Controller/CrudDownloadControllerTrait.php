<?php

namespace EasyApiBundle\Util\Controller;

use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

trait CrudDownloadControllerTrait
{
    /** Download File of entity. */
    #[OA\Response(response: 200, description: 'Successful operation')]
    #[OA\Response(response: 404, description: 'Entity not found')]
    #[OA\Response(response: 405, description: 'Method not allowed')]
    #[Route(path: '/{id}/download', name: '_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function download(Request $request): Response
    {
        $this->checkDownloadRoles();

        return $this->doDownloadMedia($this->getEntityOfRequest($request));
    }
}
