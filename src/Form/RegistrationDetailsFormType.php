<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

final class RegistrationDetailsFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $nameConstraints = [
            new NotBlank(message: 'Ce champ est obligatoire.'),
            new Length(max: 80, maxMessage: 'Ce champ ne peut pas dépasser {{ limit }} caractères.'),
            new Regex(
                pattern: "/^[\p{L}][\p{L}\p{M} .'-]*$/u",
                message: 'Utilisez uniquement des lettres, espaces, apostrophes ou tirets.',
            ),
        ];

        $builder
            ->add('firstName', TextType::class, [
                'label' => 'Prénom',
                'attr' => ['autocomplete' => 'given-name', 'placeholder' => 'Votre prénom'],
                'constraints' => $nameConstraints,
            ])
            ->add('lastName', TextType::class, [
                'label' => 'Nom',
                'attr' => ['autocomplete' => 'family-name', 'placeholder' => 'Votre nom'],
                'constraints' => $nameConstraints,
            ])
            ->add('telephoneMobile', TextType::class, [
                'label' => 'Téléphone mobile',
                'attr' => ['autocomplete' => 'tel', 'inputmode' => 'tel', 'placeholder' => '06 12 34 56 78'],
                'constraints' => [
                    new NotBlank(message: 'Renseignez votre numéro de téléphone mobile.'),
                    new Regex(
                        pattern: '/^\+?[0-9\s().-]{10,20}$/',
                        message: 'Renseignez un numéro de téléphone valide.',
                    ),
                ],
            ])
            ->add('telephoneFixe', TextType::class, [
                'label' => 'Téléphone fixe',
                'required' => false,
                'attr' => ['autocomplete' => 'tel', 'inputmode' => 'tel', 'placeholder' => '03 20 00 00 00'],
                'constraints' => [
                    new Regex(
                        pattern: '/^$|^\+?[0-9\s().-]{10,20}$/',
                        message: 'Renseignez un numéro de téléphone valide.',
                    ),
                ],
            ])
            ->add('agreeTerms', CheckboxType::class, [
                'label' => 'J’accepte les conditions générales et certifie être autorisé à représenter cet établissement.',
                'constraints' => [
                    new IsTrue(message: 'Vous devez accepter les conditions pour envoyer la demande.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => null]);
    }
}
