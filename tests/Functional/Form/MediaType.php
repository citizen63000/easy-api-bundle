<?php

namespace EasyApiBundle\Tests\Functional\Form;

use EasyApiBundle\Form\Type\MediaUploader\AbstractMediaType;
use EasyApiBundle\Tests\Functional\Fixtures\Entity\Media;

final class MediaType extends AbstractMediaType
{
    protected static ?string $dataClass = Media::class;
}
