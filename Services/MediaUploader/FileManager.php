<?php

namespace EasyApiBundle\Services\MediaUploader;

use EasyApiBundle\Entity\MediaUploader\AbstractMedia;
use EasyApiBundle\Exception\ApiProblemException;
use EasyApiBundle\Util\ApiProblem;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Vich\UploaderBundle\Storage\StorageInterface;

class FileManager
{
    protected StorageInterface $fileSystemStorage;

    public function __construct(StorageInterface $fileSystemStorage)
    {
        $this->fileSystemStorage = $fileSystemStorage;
    }

    public function createFromWebUrl(string $class, string $url): AbstractMedia
    {
        if (!is_a($class, AbstractMedia::class, true)) {
            throw new \InvalidArgumentException(sprintf('%s must be an instance of %s', $class, AbstractMedia::class));
        }

        $media = new $class();

        $fileData = file_get_contents($url);
        $tmpFilePath = '/tmp/'.md5(uniqid());
        (new Filesystem())->dumpFile($tmpFilePath, $fileData);
        $mimeType = finfo_buffer(finfo_open(), $fileData, FILEINFO_MIME_TYPE);
        $fileInfo = pathinfo(parse_url($url, PHP_URL_PATH));
        $originalFileName = "{$fileInfo['filename']}.{$fileInfo['extension']}";
        $uploadedFile = new UploadedFile($tmpFilePath, $originalFileName, $mimeType, null, true);
        $media->setFile($uploadedFile);

        return $media;
    }

    /**
     * @param string $path
     * @param string $filename
     * @return StreamedResponse
     */
    public function getFileStreamedResponse(string $path, string $filename): StreamedResponse
    {
        if (!is_file($path) || !is_readable($path)) {
            throw $this->createFileNotFoundException($filename);
        }

        $stream = @fopen($path, 'rb');
        if (false === $stream) {
            throw $this->createFileNotFoundException($filename);
        }

        try {
            $mimeType = @mime_content_type($path);
            $stat = fstat($stream);
            if (false === $stat || !isset($stat['size'])) {
                throw $this->createFileNotFoundException($filename);
            }

            $response = new StreamedResponse(static function () use ($stream): void {
                try {
                    $output = fopen('php://output', 'wb');
                    stream_copy_to_stream($stream, $output);
                } finally {
                    fclose($stream);
                }
            });

            $response->headers->set('Content-Type', $mimeType ?: 'application/octet-stream');
            $response->headers->set('Content-Transfer-Encoding', 'binary');
            $response->headers->set('Content-Length', (string) $stat['size']);
            $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT,
                $filename
            ));
        } catch (\Throwable $exception) {
            fclose($stream);

            throw $exception;
        }

        return $response;
    }

    private function createFileNotFoundException(string $filename): ApiProblemException
    {
        return new ApiProblemException(new ApiProblem(
            Response::HTTP_NOT_FOUND,
            sprintf(ApiProblem::ENTITY_NOT_FOUND, $filename)
        ));
    }

    /**
     * Return the system path of a file type in vich system.
     *
     * @param $entity
     * @param string $vichName Name of the file in vich configuration
     * @return string|null
     */
    public function getFileSystemPath($entity, string $vichName = 'file'): ?string
    {
        return $this->fileSystemStorage->resolvePath($entity, $vichName);
    }

    /**
     * Return the web path of a file type in vich system.
     *
     * @param $entity
     * @param string $vichName Name of the file in vich configuration
     *
     * @return string|null
     */
    public function getFileWebPath($entity, string $vichName = 'file'): ?string
    {
        return $this->fileSystemStorage->resolveUri($entity, $vichName);
    }
}
