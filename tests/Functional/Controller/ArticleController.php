<?php

namespace EasyApiBundle\Tests\Functional\Controller;

use EasyApiBundle\Annotation\GetFormParameter;
use EasyApiBundle\Controller\AbstractApiController;
use EasyApiBundle\Tests\Functional\Fixtures\Entity\Article;
use EasyApiBundle\Tests\Functional\Form\ArticleSearchType;
use EasyApiBundle\Util\Controller\CrudDownloadControllerTrait;
use EasyApiBundle\Util\Controller\CrudGetControllerTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/articles', name: 'functional_article_')]
final class ArticleController extends AbstractApiController
{
    use CrudDownloadControllerTrait;
    use CrudGetControllerTrait;

    public const ?string entityClass = Article::class;

    public const ?array serializationGroups = ['article', 'abstract_base_entity_id'];

    #[Route(path: '/search', name: 'search', methods: ['GET'])]
    #[GetFormParameter(type: ArticleSearchType::class)]
    public function search(Request $request): Response
    {
        return $this->renderResponse('[]');
    }
}
