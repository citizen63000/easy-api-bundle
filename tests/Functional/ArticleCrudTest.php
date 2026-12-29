<?php

namespace EasyApiBundle\Tests\Functional;

use EasyApiBundle\Tests\Functional\Fixtures\Entity\Article;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ArticleCrudTest extends JwtFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
    }

    public function testInvalidArticleIsNotPersisted(): void
    {
        $request = $this->authorize(
            Request::create('/api/articles', 'POST', ['title' => '']),
            $this->createToken()
        );

        $response = $this->handleRequest($request);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame(0, $this->entityManager->getRepository(Article::class)->count([]));
    }

    public function testAuthenticatedCrudWorkflow(): void
    {
        $token = $this->createToken();
        $createRequest = $this->authorize(
            Request::create('/api/articles', 'POST', ['title' => 'Alpha']),
            $token
        );

        $createResponse = $this->handleRequest($createRequest);

        self::assertSame(Response::HTTP_CREATED, $createResponse->getStatusCode());
        $created = $this->decode($createResponse);
        self::assertSame('Alpha', $created['title']);
        $id = $created['id'];
        $article = $this->entityManager->find(Article::class, $id);
        self::assertInstanceOf(Article::class, $article);
        self::assertNotNull($article->getCreatedAt());
        self::assertNotNull($article->getUpdatedAt());

        $readResponse = $this->handleRequest(
            $this->authorize(Request::create('/api/articles/'.$id), $token)
        );
        self::assertSame(Response::HTTP_OK, $readResponse->getStatusCode());
        self::assertSame('Alpha', $this->decode($readResponse)['title']);

        $updateResponse = $this->handleRequest($this->authorize(
            Request::create('/api/articles/'.$id, 'PUT', ['title' => 'Alpha updated']),
            $token
        ));
        self::assertSame(Response::HTTP_OK, $updateResponse->getStatusCode());
        self::assertSame('Alpha updated', $this->decode($updateResponse)['title']);

        $this->entityManager->clear();
        $reloadedResponse = $this->handleRequest(
            $this->authorize(Request::create('/api/articles/'.$id), $token)
        );
        self::assertSame('Alpha updated', $this->decode($reloadedResponse)['title']);

        $deleteResponse = $this->handleRequest($this->authorize(
            Request::create('/api/articles/'.$id, 'DELETE'),
            $token
        ));
        self::assertSame(Response::HTTP_NO_CONTENT, $deleteResponse->getStatusCode());
        self::assertSame('', (string) $deleteResponse->getContent());

        $this->entityManager->clear();
        $missingResponse = $this->handleRequest(
            $this->authorize(Request::create('/api/articles/'.$id), $token)
        );
        self::assertSame(Response::HTTP_NOT_FOUND, $missingResponse->getStatusCode());
        self::assertNull($this->entityManager->find(Article::class, $id));
    }

    private function decode(Response $response): array
    {
        return json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}
