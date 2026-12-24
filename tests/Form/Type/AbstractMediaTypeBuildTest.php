<?php

namespace EasyApiBundle\Tests\Form\Type;

use EasyApiBundle\Entity\MediaUploader\AbstractMedia;
use EasyApiBundle\Form\Type\MediaUploader\AbstractMediaType;
use EasyApiBundle\Tests\Fixtures\Media\TestMedia;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

class AbstractMediaTypeBuildTest extends TestCase
{
    private array $originalMediaConfiguration = [];

    protected function setUp(): void
    {
        $this->originalMediaConfiguration = [
            'isImage' => AbstractMedia::$isImage,
            'minWidth' => AbstractMedia::$minWidth,
            'maxWidth' => AbstractMedia::$maxWidth,
            'minHeight' => AbstractMedia::$minHeight,
            'maxHeight' => AbstractMedia::$maxHeight,
            'minRatio' => AbstractMedia::$minRatio,
            'maxRatio' => AbstractMedia::$maxRatio,
        ];
        AbstractMedia::$isImage = true;
        AbstractMedia::$minWidth = 100;
        AbstractMedia::$maxWidth = 1000;
        AbstractMedia::$minHeight = 200;
        AbstractMedia::$maxHeight = 2000;
        AbstractMedia::$minRatio = 1;
        AbstractMedia::$maxRatio = 2;
    }

    protected function tearDown(): void
    {
        foreach ($this->originalMediaConfiguration as $property => $value) {
            AbstractMedia::$$property = $value;
        }
    }

    public function testBuildFormAddsFieldsConstraintsAndEventListeners(): void
    {
        $calls = [];
        $listeners = [];
        $builder = $this->createMock(FormBuilderInterface::class);
        $builder->expects(self::exactly(2))
            ->method('add')
            ->willReturnCallback(static function (string $name, ?string $type = null, array $options = []) use (&$calls, $builder): FormBuilderInterface {
                $calls[] = [$name, $type, $options];

                return $builder;
            });
        $builder->expects(self::exactly(4))
            ->method('addEventListener')
            ->willReturnCallback(static function (string $event, callable $listener) use (&$listeners, $builder): FormBuilderInterface {
                $listeners[] = [$event, $listener];

                return $builder;
            });
        $length = new Assert\Length(['max' => 10]);
        $type = new BuildImageType();

        $type->buildForm($builder, [
            'required' => true,
            'validation_groups' => [
                'NotBlank' => ['filename' => ['creation']],
                'Blank' => ['file' => ['iteration']],
            ],
            'constraints' => [Assert\NotBlank::class, $length],
        ]);

        self::assertSame(['filename', 'file'], array_column($calls, 0));
        self::assertSame(TextType::class, $calls[0][1]);
        self::assertSame(FileType::class, $calls[1][1]);
        self::assertTrue($calls[0][2]['required']);
        self::assertFalse($calls[1][2]['required']);
        self::assertSame(['widget' => 'filename'], $calls[0][2]['attr']);
        self::assertSame('file', $calls[1][2]['attr']['widget']);
        self::assertSame(['creation'], $calls[0][2]['constraints'][0]->groups);
        self::assertInstanceOf(Assert\Blank::class, $calls[0][2]['constraints'][1]);
        self::assertInstanceOf(Assert\NotBlank::class, $calls[0][2]['constraints'][2]);
        self::assertSame($length, $calls[0][2]['constraints'][3]);
        self::assertInstanceOf(Assert\NotBlank::class, $calls[1][2]['constraints'][0]);
        self::assertSame(['iteration'], $calls[1][2]['constraints'][1]->groups);
        self::assertInstanceOf(Assert\Image::class, $calls[1][2]['constraints'][2]);
        self::assertSame([
            FormEvents::PRE_SUBMIT,
            FormEvents::POST_SUBMIT,
            FormEvents::PRE_SUBMIT,
            FormEvents::POST_SUBMIT,
        ], array_column($listeners, 0));

        $event = new FormEvent($this->createMock(FormInterface::class), [
            'file' => 'data:text/plain;base64,'.base64_encode('hello'),
            'filename' => 'hello.txt',
        ]);
        $listeners[2][1]($event);
        $file = $event->getData()['file'];
        try {
            self::assertInstanceOf(UploadedFile::class, $file);
            self::assertSame('hello.txt', $event->getData()['filename']);
            self::assertSame('hello', file_get_contents($file->getPathname()));
        } finally {
            unlink($file->getPathname());
        }

        $media = new TestMedia();
        $media->setFilename('hello.txt');
        $event = new FormEvent($this->createMock(FormInterface::class), $media);
        $listeners[3][1]($event);
        self::assertSame('hello.txt', $media->getOriginalFilename());
        self::assertSame($media, $event->getData());
    }

    public function testBuildFormUsesDefaultGroupForEmptyValidationGroups(): void
    {
        $calls = [];
        $builder = $this->createMock(FormBuilderInterface::class);
        $builder->method('addEventListener')->willReturnSelf();
        $builder->expects(self::exactly(2))
            ->method('add')
            ->willReturnCallback(static function (string $name, ?string $type = null, array $options = []) use (&$calls, $builder): FormBuilderInterface {
                $calls[] = [$name, $type, $options];

                return $builder;
            });

        (new BuildImageType())->buildForm($builder, [
            'required' => false,
            'validation_groups' => ['NotBlank' => []],
            'constraints' => [],
        ]);

        self::assertInstanceOf(Assert\NotBlank::class, $calls[0][2]['constraints'][0]);
        self::assertSame(['Default'], $calls[0][2]['constraints'][0]->groups);
    }

    public function testBuildFormRejectsUnknownValidationGroup(): void
    {
        $builder = $this->createMock(FormBuilderInterface::class);
        $builder->method('addEventListener')->willReturnSelf();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('.options.validation_groups.unknown.invalid');

        (new BuildImageType())->buildForm($builder, [
            'required' => false,
            'validation_groups' => ['NotBlank' => ['unknown' => ['creation']]],
            'constraints' => [],
        ]);
    }

    public function testImageValidationOptionsIncludeDimensions(): void
    {
        self::assertSame([
            'mimeTypes' => ['image/png'],
            'maxSize' => '2M',
            'minWidth' => 100,
            'maxWidth' => 1000,
            'minHeight' => 200,
            'maxHeight' => 2000,
            'minRatio' => 1,
            'maxRatio' => 2,
        ], BuildImageType::validationOptions());
        $attributes = BuildImageType::fileAttributes();
        self::assertSame(100, $attributes['min_width']);
        self::assertSame(1000, $attributes['max_width']);
        self::assertSame(['png'], $attributes['extensions']);
    }
}

class BuildImageType extends AbstractMediaType
{
    protected static ?string $dataClass = BuildImageMedia::class;

    public static function validationOptions(): array
    {
        return parent::getFileValidationOptions();
    }

    public static function fileAttributes(): array
    {
        return parent::getFileAttr();
    }
}

class BuildImageMedia extends TestMedia
{
    public static array $mimeTypes = ['image/png'];
    public static ?string $maxsize = '2M';
}
