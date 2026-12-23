<?php

namespace EasyApiBundle\Tests\Form\Type;

use EasyApiBundle\Form\Model\User\ResetPassword;
use EasyApiBundle\Form\Type\User\ResetPasswordType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

class ResetPasswordTypeTest extends TestCase
{
    private FormFactoryInterface $formFactory;

    protected function setUp(): void
    {
        $this->formFactory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addType(new ResetPasswordType())
            ->getFormFactory();
    }

    public function testFormUsesResetPasswordModelAndBlockPrefix(): void
    {
        $form = $this->formFactory->create(ResetPasswordType::class, new ResetPassword());

        self::assertSame('resetPassword', $form->getName());
        self::assertInstanceOf(ResetPassword::class, $form->getData());
        self::assertTrue($form->has('username'));
    }

    public function testSubmitUpdatesUsername(): void
    {
        $form = $this->formFactory->create(ResetPasswordType::class);
        $form->submit(['username' => 'john']);

        self::assertTrue($form->isSynchronized());
        self::assertTrue($form->isValid());
        self::assertSame('john', $form->getData()->getUsername());
    }

    public function testUsernameIsRequired(): void
    {
        $form = $this->formFactory->create(ResetPasswordType::class);
        $form->submit(['username' => '']);

        self::assertFalse($form->isValid());
        self::assertGreaterThan(0, count($form->get('username')->getErrors()));
    }
}
