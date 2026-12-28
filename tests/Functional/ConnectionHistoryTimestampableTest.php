<?php

namespace EasyApiBundle\Tests\Functional;

use DateTimeInterface;
use Doctrine\Bundle\DoctrineBundle\Mapping\MappingDriver as BundleMappingDriver;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ClassMetadataFactory;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\Persistence\Mapping\Driver\MappingDriverChain;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use EasyApiBundle\Tests\Fixtures\Entity\TestConnectionHistory;
use Gedmo\Timestampable\TimestampableListener;

final class ConnectionHistoryTimestampableTest extends FunctionalTestCase
{
    public function testTimestampableAttributesInitializeDatesWithStofListener(): void
    {
        $configuration = $this->entityManager->getConfiguration();
        $driver = $configuration->getMetadataDriverImpl();
        if ($driver instanceof BundleMappingDriver) {
            $driver = $driver->getDriver();
        }
        self::assertInstanceOf(MappingDriverChain::class, $driver);
        $driver->addDriver(
            new AttributeDriver([dirname(__DIR__).'/Fixtures/Entity'], true),
            'EasyApiBundle\\Tests\\Fixtures\\Entity'
        );

        $metadata = new ClassMetadata(TestConnectionHistory::class);
        $reflectionService = new RuntimeReflectionService();
        $metadata->initializeReflection($reflectionService);
        $metadata->mapField(['fieldName' => 'loginDate', 'type' => 'datetime']);
        $metadata->mapField(['fieldName' => 'lastActionDate', 'type' => 'datetime']);
        $metadata->wakeupReflection($reflectionService);

        $metadataFactory = $this->createMock(ClassMetadataFactory::class);
        $metadataFactory->method('hasMetadataFor')->willReturn(false);
        $metadataFactory->method('isTransient')->willReturn(true);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getConfiguration')->willReturn($configuration);
        $entityManager->method('getConnection')->willReturn($this->entityManager->getConnection());
        $entityManager->method('getMetadataFactory')->willReturn($metadataFactory);
        $entityManager->method('getClassMetadata')->with(TestConnectionHistory::class)->willReturn($metadata);

        $listener = $this->container->get('stof_doctrine_extensions.listener.timestampable');
        self::assertInstanceOf(TimestampableListener::class, $listener);
        $listener->loadMetadataForObjectClass($entityManager, $metadata);

        $history = new TestConnectionHistory();
        $event = (new \ReflectionClass(PrePersistEventArgs::class))->newInstanceWithoutConstructor();
        $eventReflection = new \ReflectionClass(\Doctrine\Persistence\Event\LifecycleEventArgs::class);
        $eventReflection->getProperty('object')->setValue($event, $history);
        $eventReflection->getProperty('objectManager')->setValue($event, $entityManager);
        $listener->prePersist($event);

        self::assertInstanceOf(DateTimeInterface::class, $history->getLoginDate());
        self::assertInstanceOf(DateTimeInterface::class, $history->getLastActionDate());
    }
}
