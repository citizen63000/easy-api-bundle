<?php

namespace EasyApiBundle\Form\Model\User;

class ResetPassword
{
    /**
     * @var string
     */
    private string $username;

    /**
     * @return string
     */
    public function getUsername() :string
    {
        return $this->username;
    }

    /**
     * @param string $username
     */
    public function setUsername(string $username): void
    {
        $this->username = $username;
    }
}