<?php

namespace EasyApiBundle\Tests\Form\Serializer;

use EasyApiBundle\Form\Serializer\FormErrorsSerializer;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\Validation;

class FormErrorsSerializerTest extends TestCase
{
    private FormFactoryInterface $formFactory;
    private Logger $logger;
    private FormErrorsSerializer $serializer;

    protected function setUp(): void
    {
        $this->formFactory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory();
        $this->logger = $this->createMock(Logger::class);
        $this->serializer = new FormErrorsSerializer($this->logger);
    }

    public function testRootFormErrorIsReturned(): void
    {
        $form = $this->formFactory->createNamed('user', FormType::class);
        $form->addError(new FormError('Global error'));

        self::assertSame(['Global error'], $this->serializer->serializeFormErrors($form));
    }

    public function testNotBlankErrorIsNormalizedAndFlattened(): void
    {
        $form = $this->formFactory->createNamedBuilder('user', FormType::class)
            ->add('username', TextType::class, ['constraints' => [new NotBlank()]])
            ->getForm();
        $form->submit(['username' => '']);

        self::assertSame(
            ['user_username' => 'user.username.required'],
            $this->serializer->serializeFormErrors($form, true, true)
        );
    }

    public function testNestedErrorsAreFlattenedWithCustomGlue(): void
    {
        $profile = $this->formFactory->createNamedBuilder('profile', FormType::class)
            ->add('email', TextType::class, ['constraints' => [new NotBlank()]]);
        $form = $this->formFactory->createNamedBuilder('api', FormType::class)
            ->add($profile)
            ->getForm();
        $form->submit(['profile' => ['email' => '']]);

        self::assertSame(
            ['api.profile.email' => 'api.profile.email.required'],
            $this->serializer->serializeFormErrors($form, true, true, '.')
        );
    }

    public function testRootConstraintViolationUsesCauseAndLogsException(): void
    {
        $cause = new \RuntimeException('Database unavailable');
        $violation = new ConstraintViolation(
            'Invalid value',
            'Invalid value',
            [],
            null,
            'children[username]',
            null,
            null,
            null,
            null,
            $cause
        );
        $form = $this->formFactory->createNamed('user', FormType::class);
        $form->addError(new FormError('Invalid value', null, [], null, $violation));
        $this->logger->expects(self::once())
            ->method('warning')
            ->with(self::stringContains('Database unavailable'), ['form' => 'user']);

        self::assertSame(
            ['username.invalid : Database unavailable'],
            $this->serializer->serializeFormErrors($form)
        );
    }
}
