<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Form\Model\User;

use EasyApiBundle\Form\Model\User\ResetPassword;
use PHPUnit\Framework\TestCase;

final class ResetPasswordTest extends TestCase
{
    public function testUsernameAccessor(): void
    {
        $resetPassword = new ResetPassword();
        $resetPassword->setUsername('john.doe');

        self::assertSame('john.doe', $resetPassword->getUsername());
    }
}
