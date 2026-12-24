<?php

namespace EasyApiBundle\Tests\Functional\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;
use EasyApiBundle\Entity\AbstractBaseEntity;
use Symfony\Component\Serializer\Annotation\Groups;

#[ORM\Entity]
#[ORM\Table(name: 'functional_articles')]
class Article extends AbstractBaseEntity
{
    #[ORM\Column(length: 255)]
    #[Groups(['article'])]
    private string $title;

    public function __construct(string $title = '')
    {
        parent::__construct();
        $this->title = $title;
        $now = new \DateTimeImmutable();
        $this->setCreatedAt($now);
        $this->setUpdatedAt($now);
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }
}
