<?php

namespace EasyApiBundle\Tests\Functional;

use Doctrine\Persistence\ManagerRegistry;
use EasyApiBundle\Controller\AbstractApiController;
use EasyApiBundle\Services\AbstractService;
use EasyApiBundle\Services\ListFilter;
use EasyApiBundle\Services\User\Tracking;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use EasyApiBundle\Tests\Functional\Controller\ArticleController;
use Psr\Container\ContainerInterface as PsrContainerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ContainerInterface as DiContainerInterface;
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

    public function testControllerUsesPsrLocatorForCoreTraits(): void
    {
        $controller = $this->container->get(ArticleController::class);
        $property = new \ReflectionProperty(AbstractController::class, 'container');
        $property->setAccessible(true);
        $locator = $property->getValue($controller);

        self::assertInstanceOf(ServiceLocator::class, $locator);
        self::assertInstanceOf(PsrContainerInterface::class, $locator);
        self::assertNotInstanceOf(DiContainerInterface::class, $locator);

        $getContainer = new \ReflectionMethod(AbstractApiController::class, 'getContainer');
        $getContainer->setAccessible(true);
        self::assertSame($locator, $getContainer->invoke($controller));

        $getDoctrine = new \ReflectionMethod(AbstractApiController::class, 'getDoctrine');
        $getDoctrine->setAccessible(true);
        self::assertInstanceOf(ManagerRegistry::class, $getDoctrine->invoke($controller));

        $getParameter = new \ReflectionMethod(AbstractApiController::class, 'getParameter');
        $getParameter->setAccessible(true);
        self::assertSame(TestUser::class, $getParameter->invoke($controller, 'easy_api.user_class'));
    }
}
