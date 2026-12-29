<?php

namespace EasyApiBundle\EventListener;

use EasyApiBundle\Entity\MediaUploader\FileManagerAwareInterface;
use EasyApiBundle\Services\MediaUploader\FileManager;
use Doctrine\ORM\Event\LifecycleEventArgs;

class FileManagerListener
{
    private FileManager $fileManager;

    /**
     * FileManagerListener constructor.
     * @param FileManager $fileManager
     */
    public function __construct(FileManager $fileManager)
    {
        $this->fileManager = $fileManager;
    }

    /**
     * @param LifecycleEventArgs $args
     */
    public function postLoad(LifecycleEventArgs $args): void
    {
        $entity = $args->getObject();
        if ($entity instanceof FileManagerAwareInterface) {
            $entity->setFileManager($this->fileManager);
        }
    }
}
