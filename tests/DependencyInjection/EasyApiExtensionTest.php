<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\DependencyInjection;

use EasyApiBundle\DependencyInjection\EasyApiExtension;
use EasyApiBundle\EventListener\ApiExceptionSubscriber;
use EasyApiBundle\EventListener\FileManagerListener;
use EasyApiBundle\EventListener\JWTAuthenticatedListener;
use EasyApiBundle\Tests\Fixtures\Entity\TestConnectionHistory;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class EasyApiExtensionTest extends TestCase
{
    public function testLoadFlattensConfigurationIntoParametersWithoutCompilingContainer(): void
    {
        $container = $this->loadContainer([
            'authentication' => false,
            'user_tracking' => [
                'enable' => true,
                'connection_history_class' => TestConnectionHistory::class,
            ],
            'traits' => [
                'crud' => 'App\\Controller\\CustomCrudTrait',
                'crud_get' => 'App\\Controller\\CustomGetTrait',
            ],
        ]);

        self::assertFalse($container->isCompiled());
        self::assertFalse($container->getParameter('easy_api.authentication'));
        self::assertSame(TestUser::class, $container->getParameter('easy_api.user_class'));
        self::assertTrue($container->getParameter('easy_api.user_tracking.enable'));
        self::assertSame(
            TestConnectionHistory::class,
            $container->getParameter('easy_api.user_tracking.connection_history_class')
        );
        self::assertSame('App\\Controller\\CustomCrudTrait', $container->getParameter('easy_api.traits.crud'));
        self::assertSame('App\\Controller\\CustomGetTrait', $container->getParameter('easy_api.traits.crud_get'));
        self::assertSame(
            'EasyApiBundle\\Util\\Controller\\CrudCreateControllerTrait',
            $container->getParameter('easy_api.traits.crud_create')
        );
        self::assertFalse($container->hasParameter('easy_api.user_tracking'));
        self::assertFalse($container->hasParameter('easy_api.traits'));
    }

    public function testLoadRegistersServiceDefinitionsAndEventTags(): void
    {
        $container = $this->loadContainer();

        self::assertFalse($container->isCompiled());

        self::assertTrue($container->hasDefinition('app.event.jwt_authenticated_listener'));
        $jwtAuthenticated = $container->getDefinition('app.event.jwt_authenticated_listener');
        self::assertSame(JWTAuthenticatedListener::class, $jwtAuthenticated->getClass());
        self::assertSame(
            [
                [
                    'event' => 'lexik_jwt_authentication.on_jwt_authenticated',
                    'method' => 'onJWTAuthenticated',
                ],
            ],
            $jwtAuthenticated->getTag('kernel.event_listener')
        );

        self::assertTrue($container->hasDefinition(FileManagerListener::class));
        $fileManagerListener = $container->getDefinition(FileManagerListener::class);
        self::assertTrue($fileManagerListener->isPublic());
        self::assertSame(
            [['event' => 'postLoad']],
            $fileManagerListener->getTag('doctrine.event_listener')
        );

        self::assertTrue($container->hasDefinition('app.api_exception_subscriber'));
        $exceptionSubscriber = $container->getDefinition('app.api_exception_subscriber');
        self::assertSame(ApiExceptionSubscriber::class, $exceptionSubscriber->getClass());
        self::assertTrue($exceptionSubscriber->hasTag('kernel.event_subscriber'));
        self::assertSame('%kernel.environment%', $exceptionSubscriber->getArgument(1));
    }

    private function loadContainer(array $config = []): ContainerBuilder
    {
        $config += ['user_class' => TestUser::class];

        $container = new ContainerBuilder();
        (new EasyApiExtension())->load([$config], $container);

        return $container;
    }
}
