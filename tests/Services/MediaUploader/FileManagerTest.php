<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Services\MediaUploader;

use EasyApiBundle\Exception\ApiProblemException;
use EasyApiBundle\Services\MediaUploader\FileManager;
use EasyApiBundle\Tests\Fixtures\Media\TestMedia;
use EasyApiBundle\Tests\Fixtures\Stream\FakeFileStream;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Vich\UploaderBundle\Storage\StorageInterface;

class FileManagerTest extends TestCase
{
    private array $temporaryFiles = [];

    public static function setUpBeforeClass(): void
    {
        self::assertTrue(stream_wrapper_register('easyapi', FakeFileStream::class));
    }

    public static function tearDownAfterClass(): void
    {
        self::assertTrue(stream_wrapper_unregister('easyapi'));
    }

    protected function setUp(): void
    {
        FakeFileStream::$failOpen = false;
        FakeFileStream::$stat = ['size' => 1];
        FakeFileStream::$closed = false;
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $temporaryFile) {
            if (file_exists($temporaryFile)) {
                unlink($temporaryFile);
            }
        }

        parent::tearDown();
    }

    public function testGetFileSystemPathDelegatesToStorage(): void
    {
        $media = new TestMedia();
        $storage = $this->createMock(StorageInterface::class);
        $storage->expects(self::once())
            ->method('resolvePath')
            ->with($media, 'file')
            ->willReturn('/var/uploads/media.txt');
        $fileManager = new FileManager($storage);

        $result = $fileManager->getFileSystemPath($media);

        self::assertSame('/var/uploads/media.txt', $result);
    }

    public function testGetFileWebPathDelegatesToStorageWithRequestedField(): void
    {
        $media = new TestMedia();
        $storage = $this->createMock(StorageInterface::class);
        $storage->expects(self::once())
            ->method('resolveUri')
            ->with($media, 'thumbnail')
            ->willReturn('/uploads/thumbnail.txt');
        $fileManager = new FileManager($storage);

        $result = $fileManager->getFileWebPath($media, 'thumbnail');

        self::assertSame('/uploads/thumbnail.txt', $result);
    }

    public function testGetFileStreamedResponseStreamsRealFileAndSetsHeaders(): void
    {
        $content = "first line\nsecond line\n";
        $path = $this->createTemporaryFile($content);
        $fileManager = new FileManager($this->createMock(StorageInterface::class));

        $response = $fileManager->getFileStreamedResponse($path, 'report final.txt');

        self::assertInstanceOf(StreamedResponse::class, $response);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/plain', $response->headers->get('Content-Type'));
        self::assertSame('binary', $response->headers->get('Content-Transfer-Encoding'));
        self::assertSame((string) strlen($content), $response->headers->get('Content-Length'));
        self::assertSame('attachment; filename="report final.txt"', $response->headers->get('Content-Disposition'));

        ob_start();
        try {
            $response->sendContent();
            $streamedContent = ob_get_clean();
        } catch (\Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }

        self::assertSame($content, $streamedContent);
    }

    public function testCreateFromWebUrlCreatesUploadedMedia(): void
    {
        $path = $this->createTemporaryFile('hello');
        $urlPath = $path.'.txt';
        rename($path, $urlPath);
        $this->temporaryFiles[] = $urlPath;
        $fileManager = new FileManager($this->createMock(StorageInterface::class));

        $media = $fileManager->createFromWebUrl(TestMedia::class, 'file://'.$urlPath);
        $this->temporaryFiles[] = $media->getFile()->getPathname();

        self::assertInstanceOf(TestMedia::class, $media);
        self::assertInstanceOf(UploadedFile::class, $media->getFile());
        self::assertSame(basename($urlPath), $media->getFile()->getClientOriginalName());
        self::assertSame('hello', file_get_contents($media->getFile()->getPathname()));
    }

    public function testCreateFromWebUrlRejectsInvalidMediaClass(): void
    {
        $fileManager = new FileManager($this->createMock(StorageInterface::class));

        $this->expectException(\InvalidArgumentException::class);
        $fileManager->createFromWebUrl(\stdClass::class, 'unused');
    }

    public function testCreateFromWebUrlRejectsMissingMediaClass(): void
    {
        $fileManager = new FileManager($this->createMock(StorageInterface::class));

        $this->expectException(\InvalidArgumentException::class);
        $fileManager->createFromWebUrl('App\\Entity\\MissingMedia', 'unused');
    }

    public function testGetFileStreamedResponseConvertsMissingFileToApiProblem(): void
    {
        $fileManager = new FileManager($this->createMock(StorageInterface::class));

        $this->expectException(ApiProblemException::class);
        $fileManager->getFileStreamedResponse('/path/that/does/not/exist', 'missing.txt');
    }

    public function testGetFileStreamedResponseRejectsDirectory(): void
    {
        $fileManager = new FileManager($this->createMock(StorageInterface::class));

        $this->expectException(ApiProblemException::class);
        $fileManager->getFileStreamedResponse(sys_get_temp_dir(), 'directory');
    }

    public function testGetFileStreamedResponseConvertsOpenFailureToApiProblem(): void
    {
        FakeFileStream::$failOpen = true;
        $fileManager = new FileManager($this->createMock(StorageInterface::class));

        $this->expectException(ApiProblemException::class);
        $fileManager->getFileStreamedResponse('easyapi://file', 'open-failure.txt');
    }

    public function testGetFileStreamedResponseClosesStreamWhenStatFails(): void
    {
        FakeFileStream::$stat = false;
        $fileManager = new FileManager($this->createMock(StorageInterface::class));

        try {
            $fileManager->getFileStreamedResponse('easyapi://file', 'invalid-stat.txt');
            self::fail('An ApiProblemException was expected.');
        } catch (ApiProblemException $exception) {
            self::assertSame(404, $exception->getStatusCode());
            self::assertTrue(FakeFileStream::$closed);
        }
    }

    public function testGetFileStreamedResponsePropagatesInvalidFilename(): void
    {
        $path = $this->createTemporaryFile('content');
        $fileManager = new FileManager($this->createMock(StorageInterface::class));

        $this->expectException(\InvalidArgumentException::class);
        $fileManager->getFileStreamedResponse($path, 'invalid/name.txt');
    }

    private function createTemporaryFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'easy_api_file_manager_');
        self::assertIsString($path);
        self::assertSame(strlen($content), file_put_contents($path, $content));
        $this->temporaryFiles[] = $path;

        return $path;
    }
}
