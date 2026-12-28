<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Services\MediaUploader;

use EasyApiBundle\Exception\ApiProblemException;
use EasyApiBundle\Services\MediaUploader\FileManager;
use EasyApiBundle\Services\MediaUploader\TemporaryUploadedFile;
use EasyApiBundle\Services\MediaUploader\WebUrlFetcher;
use EasyApiBundle\Tests\Fixtures\Media\TestMedia;
use EasyApiBundle\Tests\Fixtures\Stream\FakeFileStream;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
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
        $url = 'https://example.com/files/hello.txt';
        $fetcher = $this->createMock(WebUrlFetcher::class);
        $fetcher->expects(self::once())
            ->method('fetch')
            ->with($url, 1000)
            ->willReturn('hello');
        $fileManager = new FileManager($this->createMock(StorageInterface::class), $fetcher);

        $media = $fileManager->createFromWebUrl(DownloadableMedia::class, $url);
        $path = $media->getFile()->getPathname();
        $this->temporaryFiles[] = $path;

        self::assertInstanceOf(DownloadableMedia::class, $media);
        self::assertInstanceOf(UploadedFile::class, $media->getFile());
        self::assertInstanceOf(TemporaryUploadedFile::class, $media->getFile());
        self::assertSame('hello.txt', $media->getFile()->getClientOriginalName());
        self::assertSame('text/plain', $media->getFile()->getClientMimeType());
        self::assertSame('hello', file_get_contents($path));
    }

    /**
     * @dataProvider validMaxSizeProvider
     */
    public function testCreateFromWebUrlAppliesConfiguredMaxSize(?string $maxSize, int $expectedMaxBytes): void
    {
        ConfigurableDownloadMedia::$maxsize = $maxSize;
        $url = 'https://example.com/files/hello.txt';
        $fetcher = $this->createMock(WebUrlFetcher::class);
        $fetcher->expects(self::once())
            ->method('fetch')
            ->with($url, $expectedMaxBytes)
            ->willReturn('hello');
        $fileManager = new FileManager($this->createMock(StorageInterface::class), $fetcher);

        try {
            $media = $fileManager->createFromWebUrl(ConfigurableDownloadMedia::class, $url);
            $path = $media->getFile()->getPathname();
            $this->temporaryFiles[] = $path;

            self::assertSame('hello', file_get_contents($path));
        } finally {
            ConfigurableDownloadMedia::$maxsize = null;
        }
    }

    public static function validMaxSizeProvider(): array
    {
        return [
            'default null' => [null, 10485760],
            'default empty' => ['', 10485760],
            'bytes' => ['512', 512],
            'decimal kilobytes' => ['1K', 1000],
            'binary kilobytes' => ['1Ki', 1024],
            'decimal megabytes' => ['3M', 3000000],
            'binary megabytes' => ['3Mi', 3145728],
            'decimal gigabytes' => ['1G', 1000000000],
            'binary gigabytes' => ['1Gi', 1073741824],
        ];
    }

    public function testCreateFromWebUrlAcceptsFilenameWithoutExtension(): void
    {
        $url = 'https://example.com/files/README';
        $fetcher = $this->createMock(WebUrlFetcher::class);
        $fetcher->method('fetch')->willReturn('hello');
        $fileManager = new FileManager($this->createMock(StorageInterface::class), $fetcher);

        $media = $fileManager->createFromWebUrl(DownloadableMedia::class, $url);
        $this->temporaryFiles[] = $media->getFile()->getPathname();

        self::assertSame('README', $media->getFile()->getClientOriginalName());
    }

    public function testCreateFromWebUrlRemovesTemporaryFileWhenUploadIsDestroyed(): void
    {
        $fetcher = $this->createMock(WebUrlFetcher::class);
        $fetcher->method('fetch')->willReturn('hello');
        $fileManager = new FileManager($this->createMock(StorageInterface::class), $fetcher);
        $media = $fileManager->createFromWebUrl(DownloadableMedia::class, 'https://example.com/hello.txt');
        $path = $media->getFile()->getPathname();
        self::assertFileExists($path);

        unset($media);
        gc_collect_cycles();

        self::assertFileDoesNotExist($path);
    }

    public function testTemporaryUploadCleanupPreservesMovedFile(): void
    {
        $fetcher = $this->createMock(WebUrlFetcher::class);
        $fetcher->method('fetch')->willReturn('hello');
        $fileManager = new FileManager($this->createMock(StorageInterface::class), $fetcher);
        $media = $fileManager->createFromWebUrl(DownloadableMedia::class, 'https://example.com/hello.txt');
        $sourcePath = $media->getFile()->getPathname();
        $targetName = 'easy_api_moved_'.bin2hex(random_bytes(8)).'.txt';
        $targetPath = sys_get_temp_dir().'/'.$targetName;
        $this->temporaryFiles[] = $targetPath;

        $movedFile = $media->getFile()->move(sys_get_temp_dir(), $targetName);
        self::assertFileDoesNotExist($sourcePath);
        self::assertSame($targetPath, $movedFile->getPathname());

        unset($media, $movedFile);
        gc_collect_cycles();

        self::assertFileExists($targetPath);
        self::assertSame('hello', file_get_contents($targetPath));
    }

    public function testCreateFromWebUrlPropagatesDownloadFailure(): void
    {
        $fetcher = $this->createMock(WebUrlFetcher::class);
        $fetcher->method('fetch')->willThrowException(new \RuntimeException('network failed'));
        $fileManager = new FileManager($this->createMock(StorageInterface::class), $fetcher);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('network failed');
        $fileManager->createFromWebUrl(DownloadableMedia::class, 'https://example.com/hello.txt');
    }

    public function testCreateFromWebUrlRejectsDisallowedMimeWithoutCreatingTemporaryFile(): void
    {
        $filesBefore = glob(sys_get_temp_dir().'/easy_api_download_*') ?: [];
        $fetcher = $this->createMock(WebUrlFetcher::class);
        $fetcher->method('fetch')->willReturn("\x00\x01\x02\x03");
        $fileManager = new FileManager($this->createMock(StorageInterface::class), $fetcher);

        try {
            $fileManager->createFromWebUrl(DownloadableMedia::class, 'https://example.com/hello.txt');
            self::fail('A MIME type exception was expected.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('MIME type', $exception->getMessage());
        }

        self::assertSame($filesBefore, glob(sys_get_temp_dir().'/easy_api_download_*') ?: []);
    }

    public function testCreateFromWebUrlRequiresAllowedMimeTypes(): void
    {
        $fetcher = $this->createMock(WebUrlFetcher::class);
        $fetcher->expects(self::never())->method('fetch');
        $fileManager = new FileManager($this->createMock(StorageInterface::class), $fetcher);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('at least one allowed MIME type');
        $fileManager->createFromWebUrl(TestMedia::class, 'https://example.com/hello.txt');
    }

    public function testCreateFromWebUrlRejectsInvalidAllowedMimeType(): void
    {
        $fetcher = $this->createMock(WebUrlFetcher::class);
        $fetcher->expects(self::never())->method('fetch');
        $fileManager = new FileManager($this->createMock(StorageInterface::class), $fetcher);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('invalid allowed MIME type');
        $fileManager->createFromWebUrl(InvalidMimeMedia::class, 'https://example.com/hello.txt');
    }

    /**
     * @dataProvider invalidMaxSizeProvider
     */
    public function testCreateFromWebUrlRejectsInvalidMaxSize(string $maxSize): void
    {
        ConfigurableDownloadMedia::$maxsize = $maxSize;
        $fetcher = $this->createMock(WebUrlFetcher::class);
        $fetcher->expects(self::never())->method('fetch');
        $fileManager = new FileManager($this->createMock(StorageInterface::class), $fetcher);

        try {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('invalid maxsize configuration');
            $fileManager->createFromWebUrl(ConfigurableDownloadMedia::class, 'https://example.com/hello.txt');
        } finally {
            ConfigurableDownloadMedia::$maxsize = null;
        }
    }

    public static function invalidMaxSizeProvider(): array
    {
        return [
            'malformed' => ['invalid'],
            'zero' => ['0'],
            'integer overflow' => ['999999999999999999999999'],
            'maximum integer' => [(string) PHP_INT_MAX],
            'multiplier overflow' => [(string) PHP_INT_MAX.'Ki'],
            'B suffix' => ['2KB'],
            'unsupported unit' => ['1T'],
            'surrounding whitespace' => [' 4K '],
        ];
    }

    /**
     * @dataProvider invalidFilenameUrlProvider
     */
    public function testCreateFromWebUrlRejectsInvalidFilename(string $url): void
    {
        $fetcher = $this->createMock(WebUrlFetcher::class);
        $fetcher->expects(self::never())->method('fetch');
        $fileManager = new FileManager($this->createMock(StorageInterface::class), $fetcher);

        $this->expectException(\InvalidArgumentException::class);
        $fileManager->createFromWebUrl(DownloadableMedia::class, $url);
    }

    public static function invalidFilenameUrlProvider(): array
    {
        return [
            'missing path' => ['https://example.com'],
            'directory' => ['https://example.com/files/'],
            'parent directory' => ['https://example.com/files/%2E%2E'],
            'encoded slash' => ['https://example.com/files/%2Fetc'],
            'control character' => ['https://example.com/files/%00.txt'],
            'invalid port' => ['https://example.com:65536/hello.txt'],
        ];
    }

    public function testCreateFromWebUrlPropagatesTemporaryFileCreationFailure(): void
    {
        $fetcher = $this->createMock(WebUrlFetcher::class);
        $fetcher->method('fetch')->willReturn('hello');
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects(self::once())
            ->method('tempnam')
            ->willThrowException(new IOException('tempnam failed'));
        $filesystem->expects(self::never())->method('dumpFile');
        $fileManager = new FileManager($this->createMock(StorageInterface::class), $fetcher, $filesystem);

        $this->expectException(IOException::class);
        $this->expectExceptionMessage('tempnam failed');
        $fileManager->createFromWebUrl(DownloadableMedia::class, 'https://example.com/hello.txt');
    }

    public function testCreateFromWebUrlRemovesTemporaryFileWhenWriteFails(): void
    {
        $temporaryPath = tempnam(sys_get_temp_dir(), 'easy_api_download_');
        self::assertIsString($temporaryPath);
        $this->temporaryFiles[] = $temporaryPath;
        $fetcher = $this->createMock(WebUrlFetcher::class);
        $fetcher->method('fetch')->willReturn('hello');
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects(self::once())->method('tempnam')->willReturn($temporaryPath);
        $filesystem->expects(self::once())
            ->method('dumpFile')
            ->with($temporaryPath, 'hello')
            ->willThrowException(new \RuntimeException('write failed'));
        $fileManager = new FileManager($this->createMock(StorageInterface::class), $fetcher, $filesystem);

        try {
            $fileManager->createFromWebUrl(DownloadableMedia::class, 'https://example.com/hello.txt');
            self::fail('A write exception was expected.');
        } catch (\RuntimeException $exception) {
            self::assertSame('write failed', $exception->getMessage());
        }

        self::assertFileDoesNotExist($temporaryPath);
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

class DownloadableMedia extends TestMedia
{
    public static array $mimeTypes = ['text/plain'];

    public static ?string $maxsize = '1K';
}

class ConfigurableDownloadMedia extends TestMedia
{
    public static array $mimeTypes = ['text/plain'];

    public static ?string $maxsize = null;
}

class InvalidMimeMedia extends TestMedia
{
    public static array $mimeTypes = [''];
}
