<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Entity\I18n;

use EasyApiBundle\Entity\I18n\Text;
use PHPUnit\Framework\TestCase;

final class TextTest extends TestCase
{
    public function testFluentAccessorsAndTranslationCode(): void
    {
        $text = new Text();

        self::assertNull($text->getId());
        self::assertNull($text->getEnvironment());
        self::assertNull($text->getCode());
        self::assertNull($text->getValue());
        self::assertSame($text, $text->setEnvironment('FR'));
        self::assertSame($text, $text->setCode('home.title'));
        self::assertSame($text, $text->setValue('Bienvenue'));

        self::assertSame('FR', $text->getEnvironment());
        self::assertSame('home.title', $text->getCode());
        self::assertSame('Bienvenue', $text->getValue());
        self::assertSame('frhome.title', $text->getTranslationCode());
    }
}
