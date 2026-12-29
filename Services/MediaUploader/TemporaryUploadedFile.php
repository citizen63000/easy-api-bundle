<?php

namespace EasyApiBundle\Services\MediaUploader;

use Symfony\Component\HttpFoundation\File\UploadedFile;

final class TemporaryUploadedFile extends UploadedFile
{
    public function __destruct()
    {
        $path = $this->getPathname();
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
