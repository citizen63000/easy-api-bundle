<?php

namespace EasyApiBundle\Tests\Form\Type;

use EasyApiBundle\Form\Type\MediaUploader\AbstractMediaType;
use EasyApiBundle\Tests\Fixtures\Media\TestMedia;
use PHPUnit\Framework\TestCase;

class AbstractMediaTypeTest extends TestCase
{
    public function testFileValidationOptionsComeFromMediaConfiguration(): void
    {
        self::assertSame(
            ['mimeTypes' => ['image/png'], 'maxSize' => '2M'],
            TestValidatedMediaType::validationOptions()
        );
    }

    public function testFileAttributesExposeValidationForFrontend(): void
    {
        self::assertSame(
            [
                'widget' => 'file',
                'mime_types' => ['image/png'],
                'extensions' => ['png'],
                'max_size' => '2M',
            ],
            TestValidatedMediaType::fileAttributes()
        );
    }
}

class TestValidatedMediaType extends AbstractMediaType
{
    protected static ?string $dataClass = ValidatedMedia::class;

    public static function validationOptions(): array
    {
        return parent::getFileValidationOptions();
    }

    public static function fileAttributes(): array
    {
        return parent::getFileAttr();
    }
}

class ValidatedMedia extends TestMedia
{
    public static array $mimeTypes = ['image/png'];

    public static ?string $maxsize = '2M';
}
