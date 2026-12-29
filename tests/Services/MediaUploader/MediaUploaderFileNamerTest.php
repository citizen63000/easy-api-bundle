<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Services\MediaUploader;

use EasyApiBundle\Services\MediaUploader\MediaUploaderFileNamer;
use EasyApiBundle\Tests\Fixtures\Media\TestMedia;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;
use Vich\UploaderBundle\Mapping\PropertyMapping;
use Vich\UploaderBundle\Naming\NamerInterface;
use Vich\UploaderBundle\Naming\PropertyNamer;
use Vich\UploaderBundle\Util\Transliterator;

class MediaUploaderFileNamerTest extends TestCase
{
    private ?string $temporaryFile = null;

    protected function tearDown(): void
    {
        if (null !== $this->temporaryFile && file_exists($this->temporaryFile)) {
            unlink($this->temporaryFile);
        }

        parent::tearDown();
    }

    public function testNameDelegatesToCustomNamerService(): void
    {
        $media = new CustomFileNamerMedia();
        $mapping = new PropertyMapping('file', 'filename');
        $customNamer = $this->createMock(NamerInterface::class);
        $customNamer->expects(self::once())
            ->method('name')
            ->with($media, $mapping)
            ->willReturn('custom-name.txt');
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())
            ->method('get')
            ->with('app.media_file_namer')
            ->willReturn($customNamer);
        $slugger = $this->createMock(SluggerInterface::class);
        $slugger->expects(self::never())->method('slug');
        $namer = new MediaUploaderFileNamer($container, $slugger);

        $result = $namer->name($media, $mapping);

        self::assertSame('custom-name.txt', $result);
    }

    public function testNamePropagatesCustomNamerException(): void
    {
        $media = new CustomFileNamerMedia();
        $mapping = new PropertyMapping('file', 'filename');
        $customNamer = $this->createMock(NamerInterface::class);
        $customNamer->expects(self::once())
            ->method('name')
            ->with($media, $mapping)
            ->willThrowException(new \RuntimeException('Custom file namer failed'));
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())
            ->method('get')
            ->with('app.media_file_namer')
            ->willReturn($customNamer);
        $slugger = $this->createMock(SluggerInterface::class);
        $slugger->expects(self::never())->method('slug');
        $namer = new MediaUploaderFileNamer($container, $slugger);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Custom file namer failed');
        $namer->name($media, $mapping);
    }

    public function testNameUsesRealVichPropertyNamerWithGeneratedFileName(): void
    {
        $media = new PropertyNamerMedia();
        $media->setFile($this->createUploadedFile());
        $mapping = new PropertyMapping('file', 'filename');
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $slugger = $this->createMock(SluggerInterface::class);
        $slugger->expects(self::never())->method('slug');
        $namer = new MediaUploaderFileNamer($container, $slugger);

        $result = $namer->name($media, $mapping);

        self::assertSame('generated-name.txt', $result);
    }

    public function testNameUsesOrignameNamerWithTransliteratorForBundleDefault(): void
    {
        $media = new DefaultFileNamerMedia();
        $media->setFile($this->createUploadedFile());
        $mapping = new PropertyMapping('file', 'filename');
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $slugger = $this->createMock(SluggerInterface::class);
        $slugger->expects(self::never())->method('slug');
        $namer = new MediaUploaderFileNamer($container, $slugger);

        $result = $namer->name($media, $mapping);

        self::assertMatchesRegularExpression('/^[a-f0-9]{13}_original\.txt$/', $result);
    }

    public function testNameUsesNamerInterfaceInsteadOfClassNamePrefix(): void
    {
        $media = new TypeDetectedNamerMedia();
        $mapping = new PropertyMapping('file', 'filename');
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $slugger = $this->createMock(SluggerInterface::class);
        $slugger->expects(self::never())->method('slug');
        $namer = new MediaUploaderFileNamer($container, $slugger);

        $result = $namer->name($media, $mapping);

        self::assertSame('type-detected-name.txt', $result);
    }

    private function createUploadedFile(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'easy_api_file_namer_');
        self::assertIsString($path);
        $content = "plain text\n";
        self::assertSame(strlen($content), file_put_contents($path, $content));
        $this->temporaryFile = $path;

        return new UploadedFile($path, 'original.txt', 'text/plain', null, true);
    }
}

class CustomFileNamerMedia extends TestMedia
{
    protected const string fileNamer = 'app.media_file_namer';
}

class PropertyNamerMedia extends TestMedia
{
    protected const string fileNamer = PropertyNamer::class;

    public function generateFileName(): string
    {
        return 'generated-name';
    }
}

class DefaultFileNamerMedia extends TestMedia
{
    protected const string fileNamer = MediaUploaderFileNamer::class;
}

class TypeDetectedNamerMedia extends TestMedia
{
    protected const string fileNamer = TypeDetectedNamer::class;
}

class TypeDetectedNamer implements NamerInterface
{
    public function __construct(Transliterator $transliterator)
    {
    }

    public function name(object $object, PropertyMapping $mapping): string
    {
        return 'type-detected-name.txt';
    }
}
