<?php

namespace App\Form;

use App\Entity\User;
use App\Security\PasswordPolicy;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;

class RegistrationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nomResponsable', TextType::class, [
                'label' => 'Nom du responsable',
                'constraints' => [
                    new Regex([
                        'pattern' => '/^\w+\s\w+$/',
                        'message' => 'Le nom du responsable doit contenir un prénom et un nom séparés par un espace.',
                    ]),
                ],
                'attr' => ['placeholder' => 'Prénom Nom'],
            ])
            ->add('adresse', TextType::class, [
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'L\'adresse est obligatoire.',
                    ]),
                    new Assert\Length([
                        'min' => 20,
                        'minMessage' => 'L\'adresse doit contenir au moins {{ limit }} caractères.',
                        'max' => 100,
                        'maxMessage' => 'L\'adresse ne peut pas dépasser {{ limit }} caractères.',
                    ]),
                ],
                'attr' => [
                    'placeholder' => 'Numéro et voie, code postal, ville',
                ],
                'label' => 'Adresse',
            ])
            ->add('telephoneMobile', TextType::class, [
                'label' => 'Téléphone mobile',
                'constraints' => [
                    new Length([
                        'min' => 10,
                        'max' => 15,
                        'minMessage' => 'Le numéro de téléphone mobile doit comporter au moins {{ limit }} caractères.',
                        'maxMessage' => 'Le numéro de téléphone mobile ne peut pas dépasser {{ limit }} caractères.',
                    ]),
                    new Regex([
                        'pattern' => '/^\+?[0-9]{10,15}$/',
                        'message' => 'Veuillez entrer un numéro de téléphone valide (ex : +1234567890).'
                    ])
                ],
                'attr' => ['placeholder' => 'Ex. 0612345678'],
            ])
            ->add('agreeTerms', CheckboxType::class, [
                'mapped' => false,
                'label' => 'J’accepte les conditions générales',
                'constraints' => [
                    new IsTrue([
                        'message' => 'Vous devez accepter les conditions générales.',
                    ]),
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Adresse e-mail',
                'constraints' => [
                    new Email([
                        'message' => 'L\'adresse e-mail "{{ value }}" n\'est pas valide.', // Message d'erreur personnalisé
                    ]),
                ],
                'attr' => ['placeholder' => 'nom@entreprise.fr'],
            ])
            ->add('nomSociete', TextType::class, [
                'label' => 'Nom de la société',
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'Le nom de la société ne peut pas être vide.',
                    ]),
                    new Assert\Length([
                        'max' => 20,
                        'maxMessage' => 'Le nom de la société ne peut pas dépasser {{ limit }} caractères.',
                    ]),
                    new Assert\Regex([
                        'pattern' => '/^[a-zA-Z0-9\s\-\.]+$/',
                        'message' => 'Le nom de la société ne peut contenir que des lettres, des chiffres, des espaces, des tirets et des points.',
                    ]),
                ],
                'attr' => [
                    'placeholder' => 'Ex. SYM Boost',
                ],
            ])
            ->add('numeroSiret', TextType::class, [
                'label' => 'Numéro SIRET',
                'constraints' => [
                    new Assert\NotBlank(['message' => 'Le numéro SIRET ne peut pas être vide.']),
                    new Assert\Length([
                        'min' => 14,
                        'max' => 14,
                        'exactMessage' => 'Le numéro SIRET doit contenir exactement 14 chiffres.',
                    ]),
                    new Assert\Regex([
                        'pattern' => '/^\d{14}$/',
                        'message' => 'Le numéro SIRET doit être composé uniquement de chiffres.',
                    ]),
                ],
                'attr' => [
                    'inputmode' => 'numeric',
                    'placeholder' => '14 chiffres',
                ],
            ])
            ->add('plainPassword', PasswordType::class, [
                'label' => 'Mot de passe',
                // instead of being set onto the object directly,
                // this is read and encoded in the controller
                'mapped' => false,
                'attr' => [
                    'autocomplete' => 'new-password',
                    'placeholder' => '6 caractères minimum, lettres et chiffres',
                ],
                'help' => PasswordPolicy::SIMPLE_HELP,
                'constraints' => [
                    new NotBlank([
                        'message' => 'Veuillez saisir un mot de passe.',
                    ]),
                    new Length([
                        'min' => 6,
                        'minMessage' => 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
                        // max length allowed by Symfony for security reasons
                        'max' => 4096,
                    ]),
                    new Regex(pattern: PasswordPolicy::SIMPLE_PATTERN, message: 'Utilisez au moins une lettre et un chiffre.'),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}
