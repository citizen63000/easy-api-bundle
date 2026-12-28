<?php

namespace EasyApiBundle\Tests\Functional;

use EasyApiBundle\Services\MediaUploader\FileManager;
use EasyApiBundle\Tests\Functional\Fixtures\Entity\Media;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class MediaWorkflowTest extends JwtFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
    }

    public function testInvalidMimeTypeIsNotPersisted(): void
    {
        $request = $this->authorize(Request::create('/api/media', 'POST', [
            'filename' => 'invalid.bin',
            'file' => 'data:application/octet-stream;base64,'.base64_encode("\x00\x01\x02\x03\xff"),
        ]), $this->createToken());

        $response = $this->handleRequest($request);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame(0, $this->entityManager->getRepository(Media::class)->count([]));
    }

    public function testAuthenticatedUploadDownloadAndDeleteWorkflow(): void
    {
        $token = $this->createToken();
        $content = 'functional upload';
        $createResponse = $this->handleRequest($this->authorize(Request::create('/api/media', 'POST', [
            'filename' => 'functional.txt',
            'file' => 'data:text/plain;base64,'.base64_encode($content),
        ]), $token));

        self::assertSame(Response::HTTP_CREATED, $createResponse->getStatusCode());
        $created = $this->decode($createResponse);
        $id = $created['id'];
        $filename = $created['filename'];
        self::assertStringEndsWith('_functional.txt', $filename);
        self::assertSame('functional.txt', $created['originalFilename']);
        self::assertSame('/media/'.$filename, $created['fileUrl']);

        $media = $this->entityManager->find(Media::class, $id);
        self::assertInstanceOf(Media::class, $media);
        $fileManager = $this->container->get(FileManager::class);
        $path = $fileManager->getFileSystemPath($media);
        self::assertIsString($path);
        self::assertFileExists($path);
        self::assertSame($content, file_get_contents($path));

        $readResponse = $this->handleRequest(
            $this->authorize(Request::create('/api/media/'.$id), $token)
        );
        self::assertSame(Response::HTTP_OK, $readResponse->getStatusCode());
        self::assertSame($filename, $this->decode($readResponse)['filename']);

        $downloadResponse = $this->handleRequest(
            $this->authorize(Request::create('/api/media/'.$id.'/download'), $token)
        );
        self::assertSame(Response::HTTP_OK, $downloadResponse->getStatusCode());
        self::assertStringStartsWith('text/plain', (string) $downloadResponse->headers->get('Content-Type'));
        self::assertSame((string) strlen($content), $downloadResponse->headers->get('Content-Length'));
        self::assertStringContainsString('attachment', (string) $downloadResponse->headers->get('Content-Disposition'));
        ob_start();
        try {
            $downloadResponse->sendContent();
            $downloadedContent = ob_get_clean();
        } catch (\Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }
        self::assertSame($content, $downloadedContent);

        $deleteResponse = $this->handleRequest($this->authorize(
            Request::create('/api/media/'.$id, 'DELETE'),
            $token
        ));
        self::assertSame(Response::HTTP_NO_CONTENT, $deleteResponse->getStatusCode());
        self::assertFileDoesNotExist($path);

        $this->entityManager->clear();
        $missingResponse = $this->handleRequest(
            $this->authorize(Request::create('/api/media/'.$id), $token)
        );
        self::assertSame(Response::HTTP_NOT_FOUND, $missingResponse->getStatusCode());
        self::assertNull($this->entityManager->find(Media::class, $id));
    }

    private function decode(Response $response): array
    {
        return json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}
