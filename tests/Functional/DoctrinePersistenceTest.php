<?php

namespace EasyApiBundle\Tests\Functional;

use DateTimeInterface;
use EasyApiBundle\Tests\Functional\Fixtures\Entity\Article;
use EasyApiBundle\Tests\Functional\Fixtures\Entity\TraitEntity;

final class DoctrinePersistenceTest extends FunctionalTestCase
{
    public function testArticleCanBePersistedAndReloaded(): void
    {
        $this->createSchema();

        $article = new Article('Persistent title');
        self::assertNull($article->getCreatedAt());
        self::assertNull($article->getUpdatedAt());

        $this->entityManager->persist($article);
        $this->entityManager->flush();

        $id = $article->getId();
        self::assertNotNull($id);
        self::assertInstanceOf(DateTimeInterface::class, $article->getCreatedAt());
        self::assertInstanceOf(DateTimeInterface::class, $article->getUpdatedAt());

        $this->entityManager->clear();
        $reloadedArticle = $this->entityManager->find(Article::class, $id);

        self::assertInstanceOf(Article::class, $reloadedArticle);
        self::assertSame('Persistent title', $reloadedArticle->getTitle());
        self::assertNotNull($reloadedArticle->getCreatedAt());
        self::assertNotNull($reloadedArticle->getUpdatedAt());
    }

    public function testArticleUpdateRefreshesOnlyUpdatedAt(): void
    {
        $this->createSchema();

        $article = new Article('Initial title');
        $this->entityManager->persist($article);
        $this->entityManager->flush();
        $createdAt = $article->getCreatedAt();
        $updatedAt = $article->getUpdatedAt();

        usleep(1_100_000);
        $article->setTitle('Updated title');
        $this->entityManager->flush();

        self::assertSame($createdAt, $article->getCreatedAt());
        self::assertGreaterThan($updatedAt->getTimestamp(), $article->getUpdatedAt()->getTimestamp());
    }

    public function testBaseEntityTraitTimestampsAreManagedByGedmo(): void
    {
        $this->createSchema();

        $entity = new TraitEntity();
        $this->entityManager->persist($entity);
        $this->entityManager->flush();

        self::assertInstanceOf(DateTimeInterface::class, $entity->getCreatedAt());
        self::assertInstanceOf(DateTimeInterface::class, $entity->getUpdatedAt());
    }
}
