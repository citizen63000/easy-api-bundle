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
    private const JWT_LISTENER_SERVICES = [
        'app.event.jwt_authenticated_listener',
        'app.event.authentication_failure_listener',
        'app.event.jwt_invalid_listener',
        'app.event.jwt_not_found_listener',
        'app.event.jwt_expired_listener',
    ];

    public function testLoadFlattensConfigurationIntoParametersWithoutCompilingContainer(): void
    {
        $container = $this->loadContainer([
            'authentication' => false,
            'user_tracking' => [
                'enable' => true,
                'connection_history_class' => TestConnectionHistory::class,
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
        self::assertFalse($container->hasParameter('easy_api.user_tracking'));
        self::assertFalse($container->hasParameter('easy_api.traits.crud'));
    }

    public function testLoadOmitsJwtListenersWhenAuthenticationIsDisabled(): void
    {
        $container = $this->loadContainer(['authentication' => false]);

        foreach (self::JWT_LISTENER_SERVICES as $service) {
            self::assertFalse($container->hasDefinition($service));
        }
        self::assertTrue($container->hasDefinition('app.api_exception_subscriber'));
    }

    public function testLoadRegistersServiceDefinitionsAndEventTags(): void
    {
        $container = $this->loadContainer();

        self::assertFalse($container->isCompiled());

        foreach (self::JWT_LISTENER_SERVICES as $service) {
            self::assertTrue($container->hasDefinition($service));
        }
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
