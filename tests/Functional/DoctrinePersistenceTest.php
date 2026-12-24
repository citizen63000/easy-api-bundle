<?php

namespace EasyApiBundle\Tests\Functional;

use EasyApiBundle\Tests\Functional\Fixtures\Entity\Article;

final class DoctrinePersistenceTest extends FunctionalTestCase
{
    public function testArticleCanBePersistedAndReloaded(): void
    {
        $this->createSchema();

        $article = new Article('Persistent title');
        $this->entityManager->persist($article);
        $this->entityManager->flush();

        $id = $article->getId();
        self::assertNotNull($id);

        $this->entityManager->clear();
        $reloadedArticle = $this->entityManager->find(Article::class, $id);

        self::assertInstanceOf(Article::class, $reloadedArticle);
        self::assertSame('Persistent title', $reloadedArticle->getTitle());
        self::assertNotNull($reloadedArticle->getCreatedAt());
        self::assertNotNull($reloadedArticle->getUpdatedAt());
    }
}
