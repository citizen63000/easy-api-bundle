<?php

namespace EasyApiBundle\Tests\Functional\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

final class ArticleSearchType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['required' => false])
            ->add('page', IntegerType::class, ['required' => false])
            ->add('publishedOn', DateType::class, ['required' => false, 'widget' => 'single_text'])
            ->add('publishedAt', DateTimeType::class, ['required' => false, 'widget' => 'single_text']);
    }
}
