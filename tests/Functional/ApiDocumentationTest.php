<?php

namespace EasyApiBundle\Tests\Functional;

use EasyApiBundle\Tests\Functional\Fixtures\Entity\Article;
use EasyApiBundle\Tests\Functional\Fixtures\Entity\Media;
use Nelmio\ApiDocBundle\Model\Model;
use Nelmio\ApiDocBundle\Model\ModelRegistry;
use Nelmio\ApiDocBundle\ModelDescriber\ObjectModelDescriber;
use OpenApi\Annotations as OA;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\PropertyInfo\PropertyInfoExtractor;
use Symfony\Component\PropertyInfo\PropertyListExtractorInterface;
use Symfony\Component\TypeInfo\Type;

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
        self::assertSame(['title', 'page', 'publishedOn', 'publishedAt'], array_column($parameters, 'name'));
        self::assertSame(['query', 'query', 'query', 'query'], array_column($parameters, 'in'));
        $schemas = array_column($parameters, 'schema', 'name');
        self::assertSame(['type' => 'string'], $schemas['title']);
        self::assertSame(['type' => 'integer'], $schemas['page']);
        self::assertSame(['type' => 'string', 'format' => 'date'], $schemas['publishedOn']);
        self::assertSame(['type' => 'string', 'format' => 'date-time'], $schemas['publishedAt']);
    }

    public function testNelmioDocumentsDownloadResponses(): void
    {
        $response = $this->handleRequest('/api-doc.json');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $documentation = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $path = '/api/articles/{id}/download';
        self::assertArrayHasKey($path, $documentation['paths']);
        $responses = $documentation['paths'][$path]['get']['responses'];
        self::assertSame([200, 404, 405], array_keys($responses));
        self::assertSame('Successful operation', $responses['200']['description']);
        self::assertSame('Entity not found', $responses['404']['description']);
        self::assertSame('Method not allowed', $responses['405']['description']);
    }

    public function testNelmioCanDescribeMediaWithoutSerializationGroups(): void
    {
        $listExtractor = new class () implements PropertyListExtractorInterface {
            public function getProperties(string $class, array $context = []): ?array
            {
                return match ($class) {
                    Media::class => ['file'],
                    File::class => ['extension'],
                    default => [],
                };
            }
        };
        $propertyInfo = new PropertyInfoExtractor(
            [$listExtractor],
            [new ReflectionExtractor()]
        );
        $describer = new ObjectModelDescriber(
            $propertyInfo,
            $this->container->get('nelmio_api_doc.object_model.property_describer'),
            ['json']
        );
        $api = new OA\OpenApi([]);
        $registry = new ModelRegistry([$describer], $api);

        $ref = $registry->register(new Model(Type::object(Media::class)));
        $registry->registerSchemas();

        self::assertSame('#/components/schemas/Media', $ref);
        $documentation = json_decode(json_encode($api, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('Media', $documentation['components']['schemas']);
        self::assertArrayNotHasKey('file', $documentation['components']['schemas']['Media']['properties'] ?? []);
    }
}
