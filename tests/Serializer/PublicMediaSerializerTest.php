<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Serializer;

use EasyApiBundle\Entity\MediaUploader\AbstractPublicMedia;
use EasyApiBundle\Serializer\PublicMediaSerializer;
use EasyApiBundle\Tests\Fixtures\Media\TestPrivateMedia;
use EasyApiBundle\Tests\Fixtures\Media\TestPublicMedia;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Vich\UploaderBundle\Storage\StorageInterface;

class PublicMediaSerializerTest extends TestCase
{
    public function testNormalizeAddsResolvedFileUrlWhenFilenameExists(): void
    {
        $media = new TestPublicMedia();
        $media->setId(17);
        $media->setFilename('public.txt');
        $context = ['groups' => ['abstract_media_full']];
        $normalizedData = ['id' => 17, 'filename' => 'public.txt'];

        $normalizer = $this->createMock(NormalizerInterface::class);
        $normalizer->expects(self::once())
            ->method('normalize')
            ->with($media, null, $context)
            ->willReturn($normalizedData);
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())
            ->method('get')
            ->with('serializer.normalizer.object')
            ->willReturn($normalizer);
        $storage = $this->createMock(StorageInterface::class);
        $storage->expects(self::once())
            ->method('resolveUri')
            ->with($media, 'file')
            ->willReturn('/uploads/public.txt');
        $serializer = new PublicMediaSerializer($container, $storage);

        $result = $serializer->normalize($media, 'json', $context);

        self::assertSame(
            ['id' => 17, 'filename' => 'public.txt', 'fileUrl' => '/uploads/public.txt'],
            $result
        );
    }

    public function testNormalizeLeavesDataUntouchedWithoutFilename(): void
    {
        $media = new TestPublicMedia();
        $media->setId(17);
        $normalizedData = ['id' => 17, 'filename' => null];

        $normalizer = $this->createMock(NormalizerInterface::class);
        $normalizer->expects(self::once())
            ->method('normalize')
            ->with($media, null, [])
            ->willReturn($normalizedData);
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())
            ->method('get')
            ->with('serializer.normalizer.object')
            ->willReturn($normalizer);
        $storage = $this->createMock(StorageInterface::class);
        $storage->expects(self::never())->method('resolveUri');
        $serializer = new PublicMediaSerializer($container, $storage);

        $result = $serializer->normalize($media);

        self::assertSame($normalizedData, $result);
        self::assertArrayNotHasKey('fileUrl', $result);
    }

    public function testSupportsNormalizationOnlyForPublicMedia(): void
    {
        $serializer = new PublicMediaSerializer(
            $this->createMock(ContainerInterface::class),
            $this->createMock(StorageInterface::class)
        );

        self::assertTrue($serializer->supportsNormalization(new TestPublicMedia()));
        self::assertFalse($serializer->supportsNormalization(new TestPrivateMedia()));
        self::assertFalse($serializer->supportsNormalization(new \stdClass()));
        self::assertSame([AbstractPublicMedia::class => true], $serializer->getSupportedTypes('json'));
        self::assertSame(['serializer.normalizer.object' => ObjectNormalizer::class], PublicMediaSerializer::getSubscribedServices());
    }
}
