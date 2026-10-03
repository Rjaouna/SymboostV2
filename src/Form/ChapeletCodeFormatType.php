<?php

namespace App\Form;

use App\Entity\ChapeletCodeFormat;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;

class ChapeletCodeFormatType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom du format',
                'attr' => ['placeholder' => 'Ex. Syma, SFR'],
                'constraints' => [new NotBlank(message: 'Le nom du format est requis.'), new Length(max: 80)],
            ])
            ->add('prefixe', TextType::class, [
                'label' => 'Préfixe',
                'attr' => ['placeholder' => 'Ex. SBL', 'maxlength' => 12, 'style' => 'text-transform: uppercase;'],
                'help' => 'Lettres et chiffres uniquement. Le préfixe est unique.',
                'constraints' => [
                    new NotBlank(message: 'Le préfixe est requis.'),
                    new Length(max: 12),
                    new Regex(pattern: '/^[A-Za-z0-9]+$/', message: 'Le préfixe ne peut contenir que des lettres et des chiffres.'),
                ],
            ])
            ->add('nombreChiffres', IntegerType::class, [
                'label' => 'Nombre de chiffres après le préfixe',
                'attr' => ['min' => 1, 'max' => 40, 'placeholder' => 'Ex. 11'],
                'constraints' => [
                    new NotBlank(message: 'Le nombre de chiffres est requis.'),
                    new Positive(message: 'Le nombre doit être supérieur à zéro.'),
                    new Range(max: 40, notInRangeMessage: 'Le nombre de chiffres doit être inférieur ou égal à {{ limit }}.'),
                ],
            ])
            ->add('actif', CheckboxType::class, [
                'label' => 'Autoriser ce format pour les nouveaux scans',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ChapeletCodeFormat::class]);
    }
}
