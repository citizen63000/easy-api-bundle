<?php

namespace EasyApiBundle\Tests\Functional;

use EasyApiBundle\Services\AbstractService;
use EasyApiBundle\Services\ListFilter;
use EasyApiBundle\Services\User\Tracking;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use Symfony\Component\DependencyInjection\ServiceLocator;

final class ServiceLocatorTest extends FunctionalTestCase
{
    public function testAbstractServicesReceiveDedicatedLocators(): void
    {
        $property = new \ReflectionProperty(AbstractService::class, 'container');
        $property->setAccessible(true);

        foreach ([ListFilter::class, Tracking::class] as $serviceId) {
            $service = $this->container->get($serviceId);
            $locator = $property->getValue($service);

            self::assertInstanceOf(ServiceLocator::class, $locator, $serviceId);
            self::assertNotSame($this->container, $locator, $serviceId);
            self::assertTrue($locator->has('parameter_bag'), $serviceId);
            self::assertSame($this->container->get('cache.app'), $locator->get('cache.app'), $serviceId);
        }

        $tracking = $this->container->get(Tracking::class);
        self::assertSame(TestUser::class, $tracking->getParameter('easy_api.user_class'));
    }
}
