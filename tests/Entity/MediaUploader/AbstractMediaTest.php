<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Entity\MediaUploader;

use EasyApiBundle\Entity\MediaUploader\AbstractMedia;
use EasyApiBundle\Entity\MediaUploader\FileManagerAwareInterface;
use EasyApiBundle\Services\MediaUploader\FileManager;
use EasyApiBundle\Tests\Fixtures\Media\TestMedia;
use EasyApiBundle\Tests\Fixtures\Media\TestMediaContainer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\File;
use Vich\UploaderBundle\Naming\OrignameNamer;

final class AbstractMediaTest extends TestCase
{
    public function testInstanceAccessors(): void
    {
        $media = new TestMedia();

        self::assertInstanceOf(FileManagerAwareInterface::class, $media);
        self::assertNull($media->getFilename());
        self::assertNull($media->getOriginalFilename());
        self::assertNull($media->getFile());
        self::assertNull($media->getDirectoryName());
        self::assertNull($media->getDirectoryValue());
        self::assertNull($media->getDirectoryNamer());
        self::assertSame(OrignameNamer::class, $media->getFileNamer());

        $file = new File(__FILE__);
        $container = new TestMediaContainer();
        $media->setFilename('stored-file.pdf');
        $media->setOriginalFilename('original-file.pdf');
        $media->setFile($file);
        $media->setDirectoryName('media');
        $media->setDirectoryValue('documents');
        $media->setContainerEntity($container);

        self::assertSame('stored-file.pdf', $media->getFilename());
        self::assertSame('original-file.pdf', $media->getOriginalFilename());
        self::assertSame($file, $media->getFile());
        self::assertSame('media', $media->getDirectoryName());
        self::assertSame('documents', $media->getDirectoryValue());
        self::assertSame($container, $media->getContainerEntity());

        $media->setFilename(null);
        $media->setOriginalFilename(null);
        $media->setFile(null);

        self::assertNull($media->getFilename());
        self::assertNull($media->getOriginalFilename());
        self::assertNull($media->getFile());
    }

    public function testStaticConfigurationAccessors(): void
    {
        $originalConfiguration = [
            'mimeTypes' => AbstractMedia::$mimeTypes,
            'maxsize' => AbstractMedia::$maxsize,
            'isImage' => AbstractMedia::$isImage,
            'minWidth' => AbstractMedia::$minWidth,
            'minHeight' => AbstractMedia::$minHeight,
            'maxWidth' => AbstractMedia::$maxWidth,
            'maxHeight' => AbstractMedia::$maxHeight,
            'minRatio' => AbstractMedia::$minRatio,
            'maxRatio' => AbstractMedia::$maxRatio,
        ];

        try {
            ConfigurableMedia::$mimeTypes = ['image/png', 'image/jpeg'];
            ConfigurableMedia::$maxsize = '10M';
            ConfigurableMedia::$isImage = true;
            ConfigurableMedia::$minWidth = 100;
            ConfigurableMedia::$minHeight = 200;
            ConfigurableMedia::$maxWidth = 300;
            ConfigurableMedia::$maxHeight = 400;
            ConfigurableMedia::$minRatio = 1;
            ConfigurableMedia::$maxRatio = 2;

            self::assertSame(['image/png', 'image/jpeg'], ConfigurableMedia::getMimeTypes());
            self::assertSame('10M', ConfigurableMedia::getMaxSize());
            self::assertTrue(ConfigurableMedia::isImage());
            self::assertSame(100, ConfigurableMedia::getMinWidth());
            self::assertSame(200, ConfigurableMedia::getMinHeight());
            self::assertSame(300, ConfigurableMedia::getMaxWidth());
            self::assertSame(400, ConfigurableMedia::getMaxHeight());
            self::assertSame(1, ConfigurableMedia::getMinRatio());
            self::assertSame(2, ConfigurableMedia::getMaxRatio());
        } finally {
            AbstractMedia::$mimeTypes = $originalConfiguration['mimeTypes'];
            AbstractMedia::$maxsize = $originalConfiguration['maxsize'];
            AbstractMedia::$isImage = $originalConfiguration['isImage'];
            AbstractMedia::$minWidth = $originalConfiguration['minWidth'];
            AbstractMedia::$minHeight = $originalConfiguration['minHeight'];
            AbstractMedia::$maxWidth = $originalConfiguration['maxWidth'];
            AbstractMedia::$maxHeight = $originalConfiguration['maxHeight'];
            AbstractMedia::$minRatio = $originalConfiguration['minRatio'];
            AbstractMedia::$maxRatio = $originalConfiguration['maxRatio'];
        }
    }

    public function testStaticConfigurationAccessorsUseLateStaticBinding(): void
    {
        self::assertTrue(OverriddenStaticMedia::isImage());
        self::assertSame(100, OverriddenStaticMedia::getMinWidth());
        self::assertSame(200, OverriddenStaticMedia::getMinHeight());
        self::assertSame(300, OverriddenStaticMedia::getMaxWidth());
        self::assertSame(400, OverriddenStaticMedia::getMaxHeight());
        self::assertSame(1, OverriddenStaticMedia::getMinRatio());
        self::assertSame(2, OverriddenStaticMedia::getMaxRatio());
    }

    public function testClonedFilenameStripsOrignamePrefixThroughLocalWrapper(): void
    {
        $media = new MediaFilenameProxy();
        $media->setFilename('64b2f9_report.pdf');

        self::assertSame('report.pdf', $media->exposeClonedFilename());
    }

    public function testClonedFilenamePrefersOriginalFilenameThroughLocalWrapper(): void
    {
        $media = new MediaFilenameProxy();
        $media->setFilename('64b2f9_report.pdf');
        $media->setOriginalFilename('original-report.pdf');

        self::assertSame('original-report.pdf', $media->exposeClonedFilename());
    }

    public function testClonedFilenameKeepsFilenameWithCustomNamerThroughLocalWrapper(): void
    {
        $media = new CustomNamerMediaFilenameProxy();
        $media->setFilename('stored-report.pdf');

        self::assertSame('stored-report.pdf', $media->exposeClonedFilename());
    }

    public function testCloneInitializesOriginalFilenameWithoutFileManager(): void
    {
        $media = new MediaFilenameProxy();
        $media->setFilename('64b2f9_report.pdf');
        $originalUuid = $media->getUuid();

        $clone = clone $media;

        self::assertSame('64b2f9_report.pdf', $clone->getFilename());
        self::assertSame('report.pdf', $clone->getOriginalFilename());
        self::assertNull($media->getOriginalFilename());
        self::assertNotSame($originalUuid, $clone->getUuid());
    }

    public function testGenerateFileNameProvidesDefaultValue(): void
    {
        $media = new TestMedia();

        self::assertSame('you_must_implement_generateFileName_method', $media->generateFileName());
    }

    public function testCloneWithFileManagerLeavesFileNullWhenSourceIsMissing(): void
    {
        $missingPath = __DIR__.'/missing-media-source.pdf';
        self::assertFileDoesNotExist($missingPath);
        $fileManager = $this->createMock(FileManager::class);
        $fileManager->expects(self::once())
            ->method('getFileSystemPath')
            ->with(self::isInstanceOf(MediaFilenameProxy::class))
            ->willReturn($missingPath);
        $media = new MediaFilenameProxy();
        $media->setFilename('64b2f9_report.pdf');
        $media->setFileManager($fileManager);

        $clone = clone $media;

        self::assertNull($clone->getFile());
    }
}

class MediaFilenameProxy extends AbstractMedia
{
    public function exposeClonedFilename(): ?string
    {
        return $this->getClonedFilename();
    }
}

final class CustomNamerMediaFilenameProxy extends MediaFilenameProxy
{
    protected const string fileNamer = 'app.media.custom_namer';
}

final class ConfigurableMedia extends AbstractMedia
{
}

final class OverriddenStaticMedia extends AbstractMedia
{
    public static bool $isImage = true;

    public static ?int $minWidth = 100;

    public static ?int $minHeight = 200;

    public static ?int $maxWidth = 300;

    public static ?int $maxHeight = 400;

    public static ?int $minRatio = 1;

    public static ?int $maxRatio = 2;
}
