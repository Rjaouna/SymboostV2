<?php

namespace App\Form;

use App\Validator\NotCompromisedPassword;
use App\Security\PasswordPolicy;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PasswordStrength;
use Symfony\Component\Validator\Constraints\Regex;

final class ProfilePasswordFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('currentPassword', PasswordType::class, [
                'label' => 'Mot de passe actuel',
                'mapped' => false,
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [
                    new NotBlank(['message' => 'Veuillez saisir votre mot de passe actuel.']),
                    new UserPassword(['message' => 'Le mot de passe actuel est incorrect.']),
                ],
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'options' => [
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'first_options' => [
                    'label' => 'Nouveau mot de passe',
                    'attr' => ['autocomplete' => 'new-password', 'minlength' => $options['require_strong_password'] ? PasswordPolicy::STRONG_MIN_LENGTH : PasswordPolicy::SIMPLE_MIN_LENGTH],
                    'help' => $options['require_strong_password'] ? PasswordPolicy::STRONG_HELP : PasswordPolicy::SIMPLE_HELP,
                    'constraints' => [
                        new NotBlank(['message' => 'Veuillez saisir un nouveau mot de passe.']),
                        new Length([
                            'min' => $options['require_strong_password'] ? PasswordPolicy::STRONG_MIN_LENGTH : PasswordPolicy::SIMPLE_MIN_LENGTH,
                            'minMessage' => 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
                            'max' => 4096,
                        ]),
                        ...($options['require_strong_password'] ? [new PasswordStrength(['message' => 'Le mot de passe doit être plus robuste.'])] : []),
                        ...(!$options['require_strong_password'] ? [new Regex(pattern: PasswordPolicy::SIMPLE_PATTERN, message: 'Utilisez au moins une lettre et un chiffre.')] : []),
                        ...($options['require_strong_password'] ? [new NotCompromisedPassword(['message' => 'Ce mot de passe a été compromis. Veuillez en choisir un autre.'])] : []),
                    ],
                ],
                'second_options' => ['label' => 'Confirmer le nouveau mot de passe'],
                'invalid_message' => 'Les deux mots de passe doivent être identiques.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['require_strong_password' => true]);
        $resolver->setAllowedTypes('require_strong_password', 'bool');
    }
}
