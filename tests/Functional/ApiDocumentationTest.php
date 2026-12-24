<?php

namespace EasyApiBundle\Tests\Functional;

use EasyApiBundle\Tests\Functional\Fixtures\Entity\Article;
use Symfony\Component\HttpFoundation\Response;

final class ApiDocumentationTest extends FunctionalTestCase
{
    public function testCrudRouteReturnsSerializedArticle(): void
    {
        $this->createSchema();

        $article = new Article('HTTP title');
        $this->entityManager->persist($article);
        $this->entityManager->flush();
        $id = $article->getId();
        $this->entityManager->clear();

        $response = $this->handleRequest('/api/articles/'.$id);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $data = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('HTTP title', $data['title']);
        self::assertSame($id, $data['id']);
    }

    public function testNelmioDocumentsCrudRouteAndFormParameters(): void
    {
        $response = $this->handleRequest('/api-doc.json');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $documentation = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('3.0.0', $documentation['openapi']);
        self::assertSame('EasyApiBundle functional API', $documentation['info']['title']);
        self::assertArrayHasKey('/api/articles/{id}', $documentation['paths']);
        self::assertArrayHasKey('get', $documentation['paths']['/api/articles/{id}']);
        self::assertArrayHasKey('/api/articles/search', $documentation['paths']);

        $parameters = $documentation['paths']['/api/articles/search']['get']['parameters'];
        self::assertSame(['title', 'page'], array_column($parameters, 'name'));
        self::assertSame(['query', 'query'], array_column($parameters, 'in'));
    }
}
