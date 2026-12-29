<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\LifecycleEventArgs;
use EasyApiBundle\Entity\MediaUploader\FileManagerAwareInterface;
use EasyApiBundle\EventListener\FileManagerListener;
use EasyApiBundle\Services\MediaUploader\FileManager;
use PHPUnit\Framework\TestCase;

final class FileManagerListenerTest extends TestCase
{
    public function testPostLoadInjectsFileManagerIntoAwareEntity(): void
    {
        $fileManager = $this->createMock(FileManager::class);
        $entity = new FileManagerAwareEntity();
        $listener = new FileManagerListener($fileManager);

        $listener->postLoad($this->createLifecycleEvent($entity));

        self::assertSame($fileManager, $entity->getFileManager());
    }

    public function testPostLoadIgnoresObjectWithoutContract(): void
    {
        $fileManager = $this->createMock(FileManager::class);
        $entity = new \stdClass();
        $listener = new FileManagerListener($fileManager);

        $result = $listener->postLoad($this->createLifecycleEvent($entity));

        self::assertNull($result);
        self::assertSame([], get_object_vars($entity));
        self::assertFalse(property_exists($entity, 'fileManager'));
    }

    public function testPostLoadIgnoresSetterWhenContractIsNotImplemented(): void
    {
        $fileManager = $this->createMock(FileManager::class);
        $entity = new FileManagerSetterWithoutContractEntity();
        $listener = new FileManagerListener($fileManager);

        $listener->postLoad($this->createLifecycleEvent($entity));

        self::assertFalse($entity->setterCalled);
    }

    private function createLifecycleEvent(object $entity): LifecycleEventArgs
    {
        return new LifecycleEventArgs(
            $entity,
            $this->createMock(EntityManagerInterface::class)
        );
    }
}

final class FileManagerAwareEntity implements FileManagerAwareInterface
{
    private ?FileManager $fileManager = null;

    public function setFileManager(FileManager $fileManager): void
    {
        $this->fileManager = $fileManager;
    }

    public function getFileManager(): ?FileManager
    {
        return $this->fileManager;
    }
}

final class FileManagerSetterWithoutContractEntity
{
    public bool $setterCalled = false;

    public function setFileManager(FileManager $fileManager): void
    {
        $this->setterCalled = true;
    }
}
