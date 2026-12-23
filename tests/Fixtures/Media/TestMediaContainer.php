<?php

namespace EasyApiBundle\Tests\Fixtures\Media;

use EasyApiBundle\Entity\AbstractBaseUniqueEntity;
use EasyApiBundle\Entity\MediaUploader\MediaContainerInterface;

class TestMediaContainer extends AbstractBaseUniqueEntity implements MediaContainerInterface
{
}
