<?php

namespace EasyApiBundle\Tests\Fixtures\Media;

use EasyApiBundle\Entity\MediaUploader\AbstractPrivateMedia;

class TestPrivateMedia extends AbstractPrivateMedia
{
    protected const ?string downloadRouteName = 'api_media';
}
