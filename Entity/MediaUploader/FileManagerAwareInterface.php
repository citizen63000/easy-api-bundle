<?php

namespace EasyApiBundle\Entity\MediaUploader;

use EasyApiBundle\Services\MediaUploader\FileManager;

interface FileManagerAwareInterface
{
    public function setFileManager(FileManager $fileManager): void;
}
