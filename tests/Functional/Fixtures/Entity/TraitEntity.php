<?php

namespace EasyApiBundle\Tests\Functional\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;
use EasyApiBundle\Entity\BaseEntityTrait;

#[ORM\Entity]
#[ORM\Table(name: 'functional_trait_entities')]
class TraitEntity
{
    use BaseEntityTrait;
}
