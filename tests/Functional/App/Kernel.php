<?php

namespace EasyApiBundle\Tests\Functional\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use EasyApiBundle\EasyApiBundle;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use EasyApiBundle\Tests\Functional\Controller\ArticleController;
use EasyApiBundle\Tests\Functional\Form\ArticleSearchType;
use FOS\RestBundle\FOSRestBundle;
use Symfony\Bundle\MonologBundle\MonologBundle;
use Nelmio\ApiDocBundle\NelmioApiDocBundle;
use Psr\Cache\CacheItemPoolInterface;
use Ramsey\Uuid\Doctrine\UuidType;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Stof\DoctrineExtensionsBundle\StofDoctrineExtensionsBundle;
use Vich\UploaderBundle\VichUploaderBundle;

final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        return [
            new FrameworkBundle(),
            new SecurityBundle(),
            new MonologBundle(),
            new DoctrineBundle(),
            new StofDoctrineExtensionsBundle(),
            new VichUploaderBundle(),
            new NelmioApiDocBundle(),
            new FOSRestBundle(),
            new EasyApiBundle(),
        ];
    }

    public function getProjectDir(): string
    {
        return dirname(__DIR__);
    }

    public function getCacheDir(): string
    {
        return $this->getProjectDir().'/var/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return $this->getProjectDir().'/var/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'easy-api-functional-tests',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'annotations' => ['enabled' => false],
            'php_errors' => ['log' => true],
            'router' => [
                'utf8' => true,
                'default_uri' => 'http://localhost',
            ],
            'form' => true,
            'property_info' => true,
            'serializer' => ['enable_attributes' => true],
            'validation' => [
                'enable_attributes' => true,
                'email_validation_mode' => 'html5',
            ],
        ]);
        $container->extension('security', [
            'firewalls' => [
                'main' => ['security' => false],
            ],
        ]);
        $container->extension('monolog', [
            'handlers' => [
                'main' => [
                    'type' => 'stream',
                    'path' => '%kernel.logs_dir%/functional.log',
                    'level' => 'debug',
                ],
            ],
        ]);
        $container->extension('doctrine', [
            'dbal' => [
                'driver' => 'pdo_sqlite',
                'memory' => true,
                'types' => ['uuid' => UuidType::class],
            ],
            'orm' => [
                'auto_generate_proxy_classes' => true,
                'enable_lazy_ghost_objects' => true,
                'auto_mapping' => false,
                'report_fields_where_declared' => true,
                'mappings' => [
                    'Functional' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => '%kernel.project_dir%/Fixtures/Entity',
                        'prefix' => 'EasyApiBundle\\Tests\\Functional\\Fixtures\\Entity',
                        'alias' => 'Functional',
                    ],
                ],
            ],
        ]);
        $container->extension('stof_doctrine_extensions', [
            'orm' => [
                'default' => ['timestampable' => true],
            ],
        ]);
        $container->extension('vich_uploader', [
            'db_driver' => 'orm',
            'storage' => 'file_system',
            'twig' => false,
            'form' => false,
            'metadata' => ['type' => 'attribute'],
            'mappings' => [
                'public_media_uploader' => [
                    'uri_prefix' => '/media',
                    'upload_destination' => '%kernel.project_dir%/var/uploads',
                    'namer' => ['service' => 'vich_uploader.namer_origname'],
                ],
            ],
        ]);
        $container->extension('nelmio_api_doc', [
            'type_info' => false,
            'documentation' => [
                'info' => [
                    'title' => 'EasyApiBundle functional API',
                    'version' => '1.0.0',
                ],
            ],
            'areas' => [
                'default' => ['path_patterns' => ['^/api/']],
            ],
        ]);
        $container->extension('fos_rest', [
            'view' => ['formats' => ['json' => true, 'xml' => false]],
        ]);
        $container->extension('easy_api', [
            'authentication' => false,
            'user_class' => TestUser::class,
        ]);

        $services = $container->services();
        $services->set('functional.serializer_cache', ArrayAdapter::class)->public();
        $services->alias(CacheItemPoolInterface::class, 'functional.serializer_cache')->public();
        $services->set(ArticleController::class)
            ->public()
            ->autowire()
            ->autoconfigure()
            ->tag('controller.service_arguments');
        $services->set(ArticleSearchType::class)
            ->autowire()
            ->autoconfigure();
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('../Controller/', 'attribute');
        $routes->add('functional_api_doc', '/api-doc.json')
            ->controller('nelmio_api_doc.controller.swagger_json')
            ->methods(['GET']);
    }
}
