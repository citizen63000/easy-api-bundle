<?php

namespace EasyApiBundle\Controller\User;

use EasyApiBundle\Controller\AbstractApiController;
use EasyApiBundle\Entity\User\AbstractUser;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;

#[Route('/user', name: 'api_user')]
class UserManagementController extends AbstractApiController
{
    public const ?string entityClass = AbstractUser::class;

    public const array serializationAttributes = ['id', 'username', 'email', 'createdAt', 'updatedAt'];

    #[Route('/me', methods: ['GET'], name: '_get_me')]
    #[OA\Response(
        response: 200,
        description: 'Successful operation',
        content: new Model(type: self::entityClass, groups: self::serializationGroups)
    )]
    #[OA\Response(response: 404, description: 'Entity not found')]
    #[OA\Response(response: 405, description: 'Method not allowed')]
    public function getMe(): Response
    {
        return $this->renderEntityResponse($this->getUser(), static::serializationGroups, [AbstractNormalizer::ATTRIBUTES => static::serializationAttributes]);
    }
}
