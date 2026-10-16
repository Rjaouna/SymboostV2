<?php

namespace App\Form;

use App\Entity\Banner;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Validator\Constraints as Assert;

class BannerType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom')
            ->add('image', FileType::class, [
                'label' => 'Image (fichier PNG ou JPEG)', // Personnaliser le label
                'mapped' => false, // Ce champ n'est pas directement lié à l'entité Banner
                'required' => $options['require_image'],
                'constraints' => array_merge(
                    [new Assert\Image(maxSize: '5M', mimeTypes: ['image/png', 'image/jpeg'])],
                    $options['require_image'] ? [new Assert\NotNull(message: 'Choisissez une image PNG ou JPEG.')] : [],
                ),
                'attr' => [
                    'accept' => 'image/png, image/jpeg', // Restreindre les types de fichiers acceptés
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Banner::class,
            'require_image' => false,
        ]);
    }
}
