<?php

namespace EasyApiBundle\Tests\Functional\Controller;

use EasyApiBundle\Controller\AbstractApiController;
use EasyApiBundle\Tests\Functional\Fixtures\Entity\Media;
use EasyApiBundle\Tests\Functional\Form\MediaType;
use EasyApiBundle\Util\Controller\CrudCreateControllerTrait;
use EasyApiBundle\Util\Controller\CrudDeleteControllerTrait;
use EasyApiBundle\Util\Controller\CrudDownloadControllerTrait;
use EasyApiBundle\Util\Controller\CrudGetControllerTrait;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/media', name: 'functional_media_')]
final class MediaController extends AbstractApiController
{
    use CrudCreateControllerTrait;
    use CrudDeleteControllerTrait;
    use CrudDownloadControllerTrait;
    use CrudGetControllerTrait;

    public const ?string entityClass = Media::class;
    public const ?string entityCreateTypeClass = MediaType::class;
    public const ?array serializationGroups = [
        'abstract_base_entity_id',
        'abstract_media_filename',
        'abstract_media_original_filename',
    ];
}
