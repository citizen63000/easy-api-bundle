<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\LifecycleEventArgs;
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

    public function testPostLoadIgnoresObjectWithoutFileManagerSetter(): void
    {
        $fileManager = $this->createMock(FileManager::class);
        $entity = new \stdClass();
        $listener = new FileManagerListener($fileManager);

        $result = $listener->postLoad($this->createLifecycleEvent($entity));

        self::assertNull($result);
        self::assertSame([], get_object_vars($entity));
        self::assertFalse(property_exists($entity, 'fileManager'));
    }

    private function createLifecycleEvent(object $entity): LifecycleEventArgs
    {
        return new LifecycleEventArgs(
            $entity,
            $this->createMock(EntityManagerInterface::class)
        );
    }
}

final class FileManagerAwareEntity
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
