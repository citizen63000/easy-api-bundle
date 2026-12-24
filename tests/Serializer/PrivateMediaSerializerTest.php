<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Serializer;

use EasyApiBundle\Entity\MediaUploader\AbstractPrivateMedia;
use EasyApiBundle\Serializer\PrivateMediaSerializer;
use EasyApiBundle\Tests\Fixtures\Media\TestPrivateMedia;
use EasyApiBundle\Tests\Fixtures\Media\TestPublicMedia;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;

class PrivateMediaSerializerTest extends TestCase
{
    public function testNormalizeAddsAbsoluteDownloadUrlWhenFilenameExists(): void
    {
        $media = new TestPrivateMedia();
        $media->setId(7);
        $media->setFilename('private.txt');
        $context = ['groups' => ['abstract_media_full']];
        $normalizedData = ['id' => 7, 'filename' => 'private.txt'];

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
        $router = $this->createMock(RouterInterface::class);
        $router->expects(self::once())
            ->method('generate')
            ->with('api_media_download', ['id' => 7], UrlGeneratorInterface::ABSOLUTE_PATH)
            ->willReturn('/media/7/download');
        $parameterBag = $this->createMock(ParameterBagInterface::class);
        $parameterBag->expects(self::exactly(2))
            ->method('get')
            ->willReturnMap([
                ['router.request_context.scheme', 'https'],
                ['router.request_context.host', 'api.example.test'],
            ]);
        $serializer = new PrivateMediaSerializer($container, $router, $parameterBag);

        $result = $serializer->normalize($media, 'json', $context);

        self::assertSame(
            [
                'id' => 7,
                'filename' => 'private.txt',
                'fileUrl' => 'https://api.example.test/media/7/download',
            ],
            $result
        );
    }

    public function testNormalizeLeavesDataUntouchedWithoutFilename(): void
    {
        $media = new TestPrivateMedia();
        $media->setId(7);
        $normalizedData = ['id' => 7, 'filename' => null];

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
        $router = $this->createMock(RouterInterface::class);
        $router->expects(self::never())->method('generate');
        $parameterBag = $this->createMock(ParameterBagInterface::class);
        $parameterBag->expects(self::never())->method('get');
        $serializer = new PrivateMediaSerializer($container, $router, $parameterBag);

        $result = $serializer->normalize($media);

        self::assertSame($normalizedData, $result);
        self::assertArrayNotHasKey('fileUrl', $result);
    }

    public function testSupportsNormalizationOnlyForPrivateMedia(): void
    {
        $serializer = new PrivateMediaSerializer(
            $this->createMock(ContainerInterface::class),
            $this->createMock(RouterInterface::class),
            $this->createMock(ParameterBagInterface::class)
        );

        self::assertTrue($serializer->supportsNormalization(new TestPrivateMedia()));
        self::assertFalse($serializer->supportsNormalization(new TestPublicMedia()));
        self::assertFalse($serializer->supportsNormalization(new \stdClass()));
        self::assertSame([AbstractPrivateMedia::class => true], $serializer->getSupportedTypes('json'));
        self::assertSame(['serializer.normalizer.object' => ObjectNormalizer::class], PrivateMediaSerializer::getSubscribedServices());
    }
}
