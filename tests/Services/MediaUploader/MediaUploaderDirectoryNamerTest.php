<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Services\MediaUploader;

use EasyApiBundle\Services\MediaUploader\MediaUploaderDirectoryNamer;
use EasyApiBundle\Tests\Fixtures\Media\TestMedia;
use EasyApiBundle\Tests\Fixtures\Media\TestMediaContainer;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Vich\UploaderBundle\Mapping\PropertyMapping;
use Vich\UploaderBundle\Naming\DirectoryNamerInterface;

class MediaUploaderDirectoryNamerTest extends TestCase
{
    public function testDirectoryNameDelegatesToCustomDirectoryNamerService(): void
    {
        $media = new CustomDirectoryNamerMedia();
        $mapping = $this->createPropertyMapping();
        $directoryNamer = $this->createMock(DirectoryNamerInterface::class);
        $directoryNamer->expects(self::once())
            ->method('directoryName')
            ->with($media, $mapping)
            ->willReturn('custom/directory');
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())
            ->method('get')
            ->with('app.media_directory_namer')
            ->willReturn($directoryNamer);
        $container->expects(self::never())->method('getParameter');
        $namer = new MediaUploaderDirectoryNamer($container);

        $result = $namer->directoryName($media, $mapping);

        self::assertSame('custom/directory', $result);
    }

    public function testDirectoryNamePropagatesCustomDirectoryNamerException(): void
    {
        $media = new CustomDirectoryNamerMedia();
        $mapping = $this->createPropertyMapping();
        $directoryNamer = $this->createMock(DirectoryNamerInterface::class);
        $directoryNamer->expects(self::once())
            ->method('directoryName')
            ->with($media, $mapping)
            ->willThrowException(new \RuntimeException('Custom directory namer failed'));
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())
            ->method('get')
            ->with('app.media_directory_namer')
            ->willReturn($directoryNamer);
        $container->expects(self::never())->method('getParameter');
        $namer = new MediaUploaderDirectoryNamer($container);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Custom directory namer failed');
        $namer->directoryName($media, $mapping);
    }

    public function testDirectoryNameReturnsEmptyStringWithoutConfiguration(): void
    {
        $media = new TestMedia();
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $container->expects(self::never())->method('getParameter');
        $namer = new MediaUploaderDirectoryNamer($container);

        $result = $namer->directoryName($media, $this->createPropertyMapping());

        self::assertSame('', $result);
    }

    public function testDirectoryNameReplacesContainerAndMediaUuidsInDirectoryValue(): void
    {
        $containerId = Uuid::fromString('11111111-1111-4111-8111-111111111111');
        $mediaId = Uuid::fromString('22222222-2222-4222-8222-222222222222');
        $containerEntity = new TestMediaContainer();
        $containerEntity->setUuid($containerId);
        $media = new TestMedia();
        $media->setUuid($mediaId);
        $media->setContainerEntity($containerEntity);
        $media->setDirectoryValue('containers/%container_id%/media/%object_id%');

        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $container->expects(self::never())->method('getParameter');
        $namer = new MediaUploaderDirectoryNamer($container);

        $result = $namer->directoryName($media, $this->createPropertyMapping());

        self::assertSame(
            'containers/11111111-1111-4111-8111-111111111111/media/22222222-2222-4222-8222-222222222222',
            $result
        );
    }

    public function testDirectoryNameReturnsEvaluatedConfiguredParameter(): void
    {
        $containerId = Uuid::fromString('11111111-1111-4111-8111-111111111111');
        $mediaId = Uuid::fromString('22222222-2222-4222-8222-222222222222');
        $containerEntity = new TestMediaContainer();
        $containerEntity->setUuid($containerId);
        $media = new TestMedia();
        $media->setUuid($mediaId);
        $media->setContainerEntity($containerEntity);
        $media->setDirectoryName('articles');
        $media->setDirectoryValue('ignored/%object_id%');

        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $container->expects(self::once())
            ->method('getParameter')
            ->with('media_uploader_directories_articles')
            ->willReturn('containers/%container_id%/media/%object_id%');
        $namer = new MediaUploaderDirectoryNamer($container);

        $result = $namer->directoryName($media, $this->createPropertyMapping());

        self::assertSame(
            'containers/11111111-1111-4111-8111-111111111111/media/22222222-2222-4222-8222-222222222222',
            $result
        );
    }

    private function createPropertyMapping(): PropertyMapping
    {
        return new PropertyMapping('file', 'filename');
    }
}

class CustomDirectoryNamerMedia extends TestMedia
{
    protected const ?string directoryNamer = 'app.media_directory_namer';
}
