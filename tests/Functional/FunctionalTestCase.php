<?php

namespace EasyApiBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use EasyApiBundle\Tests\Functional\App\Kernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

abstract class FunctionalTestCase extends TestCase
{
    protected Kernel $kernel;

    protected ContainerInterface $container;

    protected EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->kernel = new Kernel('functional', true);
        $this->kernel->boot();
        $this->container = $this->kernel->getContainer()->get('test.service_container');
        $this->entityManager = $this->container->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        $projectDir = $this->kernel->getProjectDir();
        $this->kernel->shutdown();

        $filesystem = new Filesystem();
        $filesystem->remove($projectDir.'/var/uploads');
        $filesystem->remove(glob($projectDir.'/var/upload-*') ?: []);
    }

    protected function createSchema(): void
    {
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        (new SchemaTool($this->entityManager))->createSchema($metadata);
    }

    protected function handleRequest(string $uri): Response
    {
        return $this->kernel->handle(Request::create($uri));
    }
}
