<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Entity\User;

use DateTimeImmutable;
use EasyApiBundle\Tests\Fixtures\Entity\TestConnectionHistory;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use PHPUnit\Framework\TestCase;

final class AbstractConnectionHistoryTest extends TestCase
{
    public function testInitializedNullableAndBooleanAccessors(): void
    {
        $history = new TestConnectionHistory();
        $history->setUserAgent(null);
        $history->setTokenValue(null);
        $history->setIp(null);
        $history->setBrowserName(null);
        $history->setBrowserVersion(null);
        $history->setBrowserEngineName(null);
        $history->setBrowserEngineVersion(null);
        $history->setOperatingSystemName(null);
        $history->setOperatingSystemVersion(null);
        $history->setDeviceModel(null);
        $history->setDeviceVersion(null);
        $history->setDeviceBrand(null);
        $history->setDeviceType(null);

        self::assertNull($history->getId());
        self::assertNull($history->getUser());
        self::assertFalse($history->isSso());
        self::assertNull($history->getUserAgent());
        self::assertNull($history->getTokenValue());
        self::assertNull($history->getIp());
        self::assertNull($history->getBrowserName());
        self::assertNull($history->getBrowserVersion());
        self::assertNull($history->getBrowserEngineName());
        self::assertNull($history->getBrowserEngineVersion());
        self::assertNull($history->getOperatingSystemName());
        self::assertNull($history->getOperatingSystemVersion());
        self::assertNull($history->getDeviceModel());
        self::assertNull($history->getDeviceVersion());
        self::assertNull($history->getDeviceBrand());
        self::assertNull($history->getDeviceType());
        self::assertFalse($history->isMobile());
        self::assertFalse($history->isTouch());
    }

    public function testAccessorsReturnInitializedValues(): void
    {
        $history = new TestConnectionHistory();
        $user = new TestUser();
        $user->setUsername('john.doe');
        $loginDate = new DateTimeImmutable('2024-04-01 10:00:00');
        $lastActionDate = new DateTimeImmutable('2024-04-01 10:15:00');

        // These dates must be initialized before calling their non-nullable getters.
        $history->setLoginDate($loginDate);
        $history->setLastActionDate($lastActionDate);
        $history->setUser($user);
        $history->setIsSso(true);
        $history->setUserAgent('Mozilla/5.0');
        $history->setTokenValue('token-value');
        $history->setIp('192.0.2.10');
        $history->setBrowserName('Firefox');
        $history->setBrowserVersion('123.0');
        $history->setBrowserEngineName('Gecko');
        $history->setBrowserEngineVersion('123.0');
        $history->setOperatingSystemName('Linux');
        $history->setOperatingSystemVersion('6.8');
        $history->setDeviceModel('Pixel');
        $history->setDeviceVersion('14');
        $history->setDeviceBrand('Google');
        $history->setDeviceType('phone');
        $history->setIsMobile(true);
        $history->setIsTouch(true);

        self::assertSame($user, $history->getUser());
        self::assertTrue($history->isSso());
        self::assertSame('Mozilla/5.0', $history->getUserAgent());
        self::assertSame('token-value', $history->getTokenValue());
        self::assertSame('192.0.2.10', $history->getIp());
        self::assertSame('Firefox', $history->getBrowserName());
        self::assertSame('123.0', $history->getBrowserVersion());
        self::assertSame('Gecko', $history->getBrowserEngineName());
        self::assertSame('123.0', $history->getBrowserEngineVersion());
        self::assertSame('Linux', $history->getOperatingSystemName());
        self::assertSame('6.8', $history->getOperatingSystemVersion());
        self::assertSame('Pixel', $history->getDeviceModel());
        self::assertSame('14', $history->getDeviceVersion());
        self::assertSame('Google', $history->getDeviceBrand());
        self::assertSame('phone', $history->getDeviceType());
        self::assertTrue($history->isMobile());
        self::assertTrue($history->isTouch());
        self::assertSame($loginDate, $history->getLoginDate());
        self::assertSame($lastActionDate, $history->getLastActionDate());
    }
}
