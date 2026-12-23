<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Model;

use EasyApiBundle\Model\FilterResult;
use PHPUnit\Framework\TestCase;

final class FilterResultTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $result = new FilterResult();

        self::assertSame([], $result->getResults());
        self::assertSame(0, $result->getNbResults());
    }

    public function testAccessorsAndDefaultNbResultsSetterValue(): void
    {
        $result = new FilterResult();
        $results = [['id' => 1], ['id' => 2]];

        $result->setResults($results);
        $result->setNbResults(12);

        self::assertSame($results, $result->getResults());
        self::assertSame(12, $result->getNbResults());

        $result->setResults([]);
        $result->setNbResults();

        self::assertSame([], $result->getResults());
        self::assertSame(0, $result->getNbResults());
    }
}
