<?php

namespace EasyApiBundle\Tests\Functional\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;
use EasyApiBundle\Entity\MediaUploader\AbstractPublicMedia;

#[ORM\Entity]
#[ORM\Table(name: 'functional_media')]
class Media extends AbstractPublicMedia
{
    public static array $mimeTypes = ['text/plain'];

    public function __construct()
    {
        parent::__construct();
        $now = new \DateTimeImmutable();
        $this->setCreatedAt($now);
        $this->setUpdatedAt($now);
        $this->file = null;
    }
}
