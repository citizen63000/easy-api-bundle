<?php

namespace EasyApiBundle\Tests\Functional;

use EasyApiBundle\Entity\MediaUploader\AbstractMedia;
use EasyApiBundle\Services\MediaUploader\FileManager;
use EasyApiBundle\Tests\Functional\Fixtures\Entity\Media;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class MediaUploadTest extends FunctionalTestCase
{
    public function testUploadedMediaIsStoredAndFileManagerIsInjectedOnLoad(): void
    {
        $this->createSchema();

        $tempFile = tempnam($this->kernel->getProjectDir().'/var', 'upload-');
        self::assertNotFalse($tempFile);
        file_put_contents($tempFile, 'functional upload');

        $media = new Media();
        $media->setFile(new UploadedFile($tempFile, 'functional.txt', 'text/plain', null, true));
        $this->entityManager->persist($media);
        $this->entityManager->flush();

        $id = $media->getId();
        $filename = $media->getFilename();
        self::assertNotNull($id);
        self::assertNotNull($filename);
        self::assertStringEndsWith('_functional.txt', $filename);

        $fileManager = $this->container->get(FileManager::class);
        $path = $fileManager->getFileSystemPath($media);
        self::assertNotNull($path);
        self::assertFileExists($path);
        self::assertSame('functional upload', file_get_contents($path));
        self::assertSame('/media/'.$filename, $fileManager->getFileWebPath($media));

        $this->entityManager->clear();
        $reloadedMedia = $this->entityManager->find(Media::class, $id);

        self::assertInstanceOf(Media::class, $reloadedMedia);
        self::assertInstanceOf(UuidInterface::class, $reloadedMedia->getUuid());
        self::assertSame($filename, $reloadedMedia->getFilename());
        $fileManagerProperty = new \ReflectionProperty(AbstractMedia::class, 'fileManager');
        self::assertSame($fileManager, $fileManagerProperty->getValue($reloadedMedia));

        $serializedMedia = $this->container->get('serializer')->serialize(
            $reloadedMedia,
            'json',
            ['groups' => ['abstract_media_filename']]
        );
        $mediaData = json_decode($serializedMedia, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($filename, $mediaData['filename']);
        self::assertSame('/media/'.$filename, $mediaData['fileUrl']);
    }
}
