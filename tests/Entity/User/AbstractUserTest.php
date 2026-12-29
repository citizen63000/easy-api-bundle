<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Entity\User;

use EasyApiBundle\Entity\User\AbstractUser;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use PHPUnit\Framework\TestCase;

final class AbstractUserTest extends TestCase
{
    public function testIdentityAccessorsAndStringConversion(): void
    {
        $user = new TestUser();

        self::assertNull($user->getEmail());
        self::assertSame('', $user->getUserIdentifier());

        $user->setUsername('john.doe');
        $user->setEmail('john@example.com');

        self::assertSame('john.doe', $user->getUsername());
        self::assertSame('john.doe', $user->getUserIdentifier());
        self::assertSame('john.doe', (string) $user);
        self::assertSame('john@example.com', $user->getEmail());

        $user->setEmail(null);
        self::assertNull($user->getEmail());
    }

    public function testAddRoleUppercasesAndDeduplicatesRoles(): void
    {
        $user = new TestUser();

        self::assertSame([], $user->getRoles());
        self::assertSame($user, $user->addRole('role_user'));
        self::assertSame($user, $user->addRole('ROLE_USER'));
        self::assertSame($user, $user->addRole('role_admin'));

        self::assertSame(['ROLE_USER', 'ROLE_ADMIN'], $user->getRoles());
        self::assertTrue($user->hasRole('role_user'));
        self::assertTrue($user->hasRole('ROLE_ADMIN'));
        self::assertFalse($user->hasRole('role_super_admin'));
    }

    public function testSetAndRemoveRoleUseCaseInsensitiveLookupAndReindexRoles(): void
    {
        $user = new TestUser();
        $user->setRoles(['ROLE_USER', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN']);

        self::assertSame(['ROLE_USER', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN'], $user->getRoles());
        self::assertSame($user, $user->removeRole('role_admin'));
        self::assertSame(['ROLE_USER', 'ROLE_SUPER_ADMIN'], $user->getRoles());

        $user->removeRole('role_missing');
        self::assertSame(['ROLE_USER', 'ROLE_SUPER_ADMIN'], $user->getRoles());
    }

    public function testAdminAndSuperAdminChecks(): void
    {
        $user = new TestUser();

        self::assertFalse($user->isAdmin());
        self::assertFalse($user->isSuperAdmin());

        $user->addRole('role_user');
        self::assertFalse($user->isAdmin());
        self::assertFalse($user->isSuperAdmin());

        $user->addRole('role_admin');
        self::assertTrue($user->isAdmin());
        self::assertFalse($user->isSuperAdmin());

        $user->removeRole('ROLE_ADMIN');
        $user->addRole('role_super_admin');
        self::assertTrue($user->isAdmin());
        self::assertTrue($user->isSuperAdmin());
    }

    public function testEnabledAccessorAndDefaultSetterValue(): void
    {
        $user = new TestUser();

        self::assertFalse($user->isEnabled());

        $user->setEnabled(true);
        self::assertTrue($user->isEnabled());

        $user->setEnabled();
        self::assertFalse($user->isEnabled());

        $user->setEnabled(true);
        $user->setEnabled(false);
        self::assertFalse($user->isEnabled());
    }

    public function testLegacyPasswordApisAreRemoved(): void
    {
        self::assertFalse(method_exists(AbstractUser::class, 'getPassword'));
        self::assertFalse(method_exists(AbstractUser::class, 'getSalt'));
    }

    public function testEraseCredentialsDoesNotChangeUserState(): void
    {
        $user = new TestUser();
        $user->setUsername('john.doe');

        $user->eraseCredentials();

        self::assertSame('john.doe', $user->getUsername());
    }

    public function testRolesOpenApiAttributeCanBeInstantiated(): void
    {
        $property = new \ReflectionProperty(TestUser::class, 'roles');
        $attributes = $property->getAttributes(\OpenApi\Attributes\Property::class);

        self::assertCount(1, $attributes);
        $attribute = $attributes[0]->newInstance();
        self::assertSame('array', $attribute->type);
        self::assertSame('string', $attribute->items->type);
    }

    public function testRolesAreMappedAsJson(): void
    {
        $property = new \ReflectionProperty(TestUser::class, 'roles');
        $attributes = $property->getAttributes(\Doctrine\ORM\Mapping\Column::class);

        self::assertCount(1, $attributes);
        self::assertSame('json', $attributes[0]->newInstance()->type);
    }
}
