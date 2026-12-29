<?php

namespace EasyApiBundle\Services\MediaUploader;

use EasyApiBundle\Entity\MediaUploader\AbstractMedia;
use EasyApiBundle\Exception\ApiProblemException;
use EasyApiBundle\Util\ApiProblem;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Validator\Constraints\File as FileConstraint;
use Symfony\Component\Validator\Exception\ConstraintDefinitionException;
use Vich\UploaderBundle\Storage\StorageInterface;

class FileManager
{
    private const DEFAULT_MAX_DOWNLOAD_BYTES = 10485760;

    protected StorageInterface $fileSystemStorage;

    private WebUrlFetcher $webUrlFetcher;

    private Filesystem $filesystem;

    public function __construct(
        StorageInterface $fileSystemStorage,
        ?WebUrlFetcher $webUrlFetcher = null,
        ?Filesystem $filesystem = null
    ) {
        $this->fileSystemStorage = $fileSystemStorage;
        $this->webUrlFetcher = $webUrlFetcher ?? new WebUrlFetcher();
        $this->filesystem = $filesystem ?? new Filesystem();
    }

    /**
     * @param class-string<AbstractMedia> $class
     *
     * The media class must allow at least one exact MIME type. Its maxsize uses the same formats as
     * Symfony's File constraint and defaults to 10 MiB. The temporary file is removed on failure and
     * when the returned uploaded file is destroyed.
     */
    public function createFromWebUrl(string $class, string $url): AbstractMedia
    {
        if (!is_a($class, AbstractMedia::class, true)) {
            throw new \InvalidArgumentException(sprintf('%s must be an instance of %s', $class, AbstractMedia::class));
        }

        $allowedMimeTypes = $this->getAllowedMimeTypes($class);
        $maxBytes = $this->resolveMaxDownloadBytes($class);
        $originalFileName = $this->getOriginalFileName($url);
        $media = new $class();
        $fileData = $this->webUrlFetcher->fetch($url, $maxBytes);
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($fileData);

        if (!is_string($mimeType) || !in_array(strtolower($mimeType), $allowedMimeTypes, true)) {
            throw new \RuntimeException(sprintf(
                'The downloaded file MIME type "%s" is not allowed for %s.',
                is_string($mimeType) ? $mimeType : 'unknown',
                $class
            ));
        }

        $tmpFilePath = $this->filesystem->tempnam(sys_get_temp_dir(), 'easy_api_download_');

        try {
            $this->filesystem->dumpFile($tmpFilePath, $fileData);
            $uploadedFile = new TemporaryUploadedFile($tmpFilePath, $originalFileName, $mimeType, null, true);
            $media->setFile($uploadedFile);
        } catch (\Throwable $exception) {
            if (is_file($tmpFilePath)) {
                @unlink($tmpFilePath);
            }

            throw $exception;
        }

        return $media;
    }

    /**
     * @param class-string<AbstractMedia> $class
     *
     * @return list<string>
     */
    private function getAllowedMimeTypes(string $class): array
    {
        $configuredMimeTypes = $class::getMimeTypes();
        if ([] === $configuredMimeTypes) {
            throw new \InvalidArgumentException(sprintf('%s must configure at least one allowed MIME type.', $class));
        }

        $allowedMimeTypes = [];
        foreach ($configuredMimeTypes as $mimeType) {
            if (!is_string($mimeType) || '' === trim($mimeType)) {
                throw new \InvalidArgumentException(sprintf('%s contains an invalid allowed MIME type.', $class));
            }
            $allowedMimeTypes[] = strtolower(trim($mimeType));
        }

        return $allowedMimeTypes;
    }

    /**
     * @param class-string<AbstractMedia> $class
     */
    private function resolveMaxDownloadBytes(string $class): int
    {
        $maxSize = $class::getMaxSize();
        if (null === $maxSize || '' === trim($maxSize)) {
            return self::DEFAULT_MAX_DOWNLOAD_BYTES;
        }

        try {
            $constraint = new FileConstraint(['maxSize' => $maxSize]);
        } catch (ConstraintDefinitionException $exception) {
            throw new \InvalidArgumentException(sprintf('%s has an invalid maxsize configuration.', $class), 0, $exception);
        }

        $bytes = $constraint->maxSize;
        if (!is_int($bytes) || $bytes < 1 || PHP_INT_MAX === $bytes) {
            throw new \InvalidArgumentException(sprintf('%s has an invalid maxsize configuration.', $class));
        }

        return $bytes;
    }

    private function getOriginalFileName(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        if (!is_string($path) || '' === $path || str_ends_with($path, '/')) {
            throw new \InvalidArgumentException('The download URL must contain a filename.');
        }

        $originalFileName = rawurldecode(basename($path));
        if (
            '' === $originalFileName
            || '.' === $originalFileName
            || '..' === $originalFileName
            || str_contains($originalFileName, '/')
            || str_contains($originalFileName, '\\')
            || 1 === preg_match('/[\x00-\x1F\x7F]/', $originalFileName)
        ) {
            throw new \InvalidArgumentException('The download URL contains an invalid filename.');
        }

        return $originalFileName;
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
