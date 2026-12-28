<?php

namespace EasyApiBundle\Tests\Functional\Form;

use EasyApiBundle\Form\Type\AbstractApiType;
use EasyApiBundle\Tests\Functional\Fixtures\Entity\Article;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class ArticleType extends AbstractApiType
{
    protected static ?string $dataClass = Article::class;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder->add('title', TextType::class, [
            'constraints' => [new Assert\NotBlank()],
        ]);
    }
}
