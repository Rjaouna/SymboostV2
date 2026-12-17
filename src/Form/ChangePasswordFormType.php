<?php

namespace App\Form;

use App\Validator\NotCompromisedPassword;
use App\Security\PasswordPolicy;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PasswordStrength;
use Symfony\Component\Validator\Constraints\Regex;

class ChangePasswordFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'options' => [
                    'attr' => [
                        'autocomplete' => 'new-password',
                    ],
                ],
                'first_options' => [
                    'attr' => ['autocomplete' => 'new-password', 'minlength' => $options['require_strong_password'] ? PasswordPolicy::STRONG_MIN_LENGTH : PasswordPolicy::SIMPLE_MIN_LENGTH],
                    'help' => $options['require_strong_password'] ? PasswordPolicy::STRONG_HELP : PasswordPolicy::SIMPLE_HELP,
                    'constraints' => [
                        new NotBlank([
                            'message' => 'Veuillez saisir un nouveau mot de passe.',
                        ]),
                        new Length([
                            'min' => $options['require_strong_password'] ? PasswordPolicy::STRONG_MIN_LENGTH : PasswordPolicy::SIMPLE_MIN_LENGTH,
                            'minMessage' => 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
                            // max length allowed by Symfony for security reasons
                            'max' => 4096,
                        ]),
                        ...($options['require_strong_password'] ? [new PasswordStrength([
                            'message' => 'Le mot de passe doit être plus robuste.',
                        ])] : []),
                        ...(!$options['require_strong_password'] ? [new Regex(pattern: PasswordPolicy::SIMPLE_PATTERN, message: 'Utilisez au moins une lettre et un chiffre.')] : []),
                        ...($options['require_strong_password'] ? [new NotCompromisedPassword([
                            'message' => 'Ce mot de passe a été compromis. Veuillez en choisir un autre.',
                        ])] : []),
                    ],
                    'label' => 'Nouveau mot de passe',
                ],
                'second_options' => [
                    'label' => 'Confirmer le mot de passe',
                ],
                'invalid_message' => 'Les deux mots de passe doivent être identiques.',
                // Instead of being set onto the object directly,
                // this is read and encoded in the controller
                'mapped' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['require_strong_password' => true]);
        $resolver->setAllowedTypes('require_strong_password', 'bool');
    }
}
