<?php

namespace App\Form;

use App\Entity\SimType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SimTypeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('imageFile', FileType::class, [
                'label' => 'Importer un visuel', 'mapped' => false, 'required' => false,
                'help' => 'PNG, JPG ou WebP · 5 Mo maximum · 6 000 pixels par côté maximum.',
                'attr' => ['accept' => 'image/png,image/jpeg,image/webp', 'data-image-preview-target' => 'input', 'data-action' => 'change->image-preview#choose'],
                'constraints' => [new Image([
                    'maxSize' => '5M', 'maxWidth' => 6000, 'maxHeight' => 6000,
                    'mimeTypes' => ['image/png', 'image/jpeg', 'image/webp'],
                    'mimeTypesMessage' => 'Choisissez une image PNG, JPG ou WebP.',
                    'maxSizeMessage' => 'Le visuel ne doit pas dépasser 5 Mo.',
                ])],
            ])
            ->add('removeImage', CheckboxType::class, [
                'label' => 'Revenir au visuel SYM Boost', 'mapped' => false, 'required' => false,
                'attr' => ['data-image-preview-target' => 'remove', 'data-action' => 'change->image-preview#restore'],
            ])
        ->add('nom', TextType::class, [
            'label' => false,
            'attr' => [
                'placeholder' => 'Nom de la carte',
            ],
        ])
            ->add('code', TextType::class, [
                'label' => false,
                'attr' => [
                    'placeholder' => 'Code de la carte (le nom sans espaces)',
                ],
            ])
            ->add('prix', TextType::class, [
                'label' => false,
                'attr' => [],
            ])
            ->add('quotaSimOffertes', IntegerType::class, [
                'label' => false,
                'required' => false,
                'help' => 'Pour les cartes offertes uniquement.',
                'attr' => [
                    'placeholder' => '* Nombre maximum de chapelets offerts',
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SimType::class,
        ]);
    }
}
