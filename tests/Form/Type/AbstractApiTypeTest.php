<?php

namespace EasyApiBundle\Tests\Form\Type;

use EasyApiBundle\Form\Type\AbstractApiType;
use EasyApiBundle\Form\Type\MediaUploader\AbstractMediaType;
use EasyApiBundle\Tests\Fixtures\Media\TestMedia;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;

class AbstractApiTypeTest extends TestCase
{
    private FormInterface $form;
    private TestContainerType $type;

    protected function setUp(): void
    {
        $formFactory = Forms::createFormFactoryBuilder()
            ->addExtension(new \Symfony\Component\Form\Extension\Validator\ValidatorExtension(
                \Symfony\Component\Validator\Validation::createValidator()
            ))
            ->addType(new TestMediaType())
            ->getFormFactory();
        $this->form = $formFactory->createBuilder(FormType::class)
            ->add('media', TestMediaType::class)
            ->getForm();
        $this->type = new TestContainerType();
    }

    public function testEmptyMediaIsRemovedBeforeSubmitAndSetToNullAfterSubmit(): void
    {
        $preSubmit = new FormEvent($this->form, ['media' => ['filename' => null, 'file' => null]]);

        $this->type->managePreSubmitAbstractMediaFiles($preSubmit);

        self::assertSame(['media' => null], $preSubmit->getData());

        $data = new MediaContainer();
        $postSubmit = new FormEvent($this->form, $data);
        $this->type->manageAbstractMediaFiles($postSubmit);

        self::assertNull($data->media);
        self::assertSame(1, $data->setterCalls);
        self::assertSame($data, $postSubmit->getData());
    }

    public function testExistingMediaIsKept(): void
    {
        $input = ['media' => ['filename' => 'existing.jpg', 'file' => null]];
        $event = new FormEvent($this->form, $input);

        $this->type->managePreSubmitAbstractMediaFiles($event);
        $data = new MediaContainer();
        $this->type->manageAbstractMediaFiles(new FormEvent($this->form, $data));

        self::assertSame($input, $event->getData());
        self::assertSame(0, $data->setterCalls);
    }

    public function testNullMediaIsAlsoRemoved(): void
    {
        $event = new FormEvent($this->form, ['media' => null]);

        $this->type->managePreSubmitAbstractMediaFiles($event);
        $data = new MediaContainer();
        $this->type->manageAbstractMediaFiles(new FormEvent($this->form, $data));

        self::assertSame(['media' => null], $event->getData());
        self::assertSame(1, $data->setterCalls);
        self::assertNull($data->media);
    }

    public function testEmptyInputIsIgnored(): void
    {
        $event = new FormEvent($this->form, []);

        $this->type->managePreSubmitAbstractMediaFiles($event);

        self::assertSame([], $event->getData());
    }
}

class TestContainerType extends AbstractApiType
{
}

class TestMediaType extends AbstractMediaType
{
    protected static ?string $dataClass = TestMedia::class;
}

class MediaContainer
{
    public ?TestMedia $media;
    public int $setterCalls = 0;

    public function __construct()
    {
        $this->media = new TestMedia();
    }

    public function setMedia(?TestMedia $media): void
    {
        ++$this->setterCalls;
        $this->media = $media;
    }
}
