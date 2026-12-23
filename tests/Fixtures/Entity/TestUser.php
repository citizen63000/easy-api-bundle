<?php

namespace EasyApiBundle\Tests\Fixtures\Entity;

use EasyApiBundle\Entity\User\AbstractUser;

class TestUser extends AbstractUser
{
    private ?string $password = null;

    public function getUserIdentifier(): string
    {
        return $this->username ?? '';
    }

    public function getPassword(): string
    {
        return $this->password ?? '';
    }

    public function setPassword(?string $password): void
    {
        $this->password = $password;
    }

    public function getSalt(): string
    {
        return '';
    }
}
