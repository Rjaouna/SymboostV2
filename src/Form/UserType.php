<?php

namespace App\Form;

use App\Entity\User;
use App\Entity\Zone;
use App\Entity\Bonus;
use App\Entity\Quota;
use App\Entity\Usage;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;

class UserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['commercial_modules']) {
            $builder->add('commercialModules', ChoiceType::class, [
                'label' => 'Accès à l’espace commercial', 'expanded' => true, 'multiple' => true,
                'required' => false, 'choices' => ['Pointage des commandes' => 'pointage', 'Mes tournées' => 'tournees', 'Vente hors tournée' => 'hors_tournee'],
            ]);
        }
        $officialCompanyDataAttributes = static function (array $attributes = []) use ($options): array {
            return array_merge(
                ['class' => 'form-control-lg'],
                $attributes,
                $options['protect_official_company_data'] ? [
                    'readonly' => true,
                    'aria-readonly' => 'true',
                    'data-sensitive-section-target' => 'input',
                ] : [],
            );
        };

        $builder
            ->add('codeClient', TextType::class, [
                'label' => 'Code Client',
            'attr' => [
                'class' => 'form-control-lg',
                'placeholder' => 'Ex : C41027544',
                'readonly' => true,
                'autocomplete' => 'off',
                'spellcheck' => 'false',

            ],
            'required' => false,
            'constraints' => [
                new Regex([
                    'pattern' => '/^[A-Za-z][0-9]{8}$/',
                    'message' => 'Le code client doit commencer par une lettre suivie de 8 chiffres. Ex : C41027544',
                ]),
                ],
        ])
            
            ->add('nomResponsable', TextType::class, [
                'label' => 'Nom resposable',
                'attr' => [
                    'class' => 'form-control-lg',
                ],
            ])
            ->add('email', TextType::class, [
                'label' => 'Adresse E-mail',
                'attr' => [
                    'class' => 'form-control-lg',
                ],
            ])

            ->add('telephoneMobile', TextType::class, [
                'label' => 'Téléphone portable',
                'attr' => [
                    'class' => 'form-control-lg',
                ],
            ])
            ->add('telephoneFixe', TextType::class, [
                'label' => 'Téléphone fixe',
                'attr' => [
                    'class' => 'form-control-lg',
                ],
                'required' => false,
            ])
            ->add('nomSociete', TextType::class, [
                'label' => 'Raison sociale',
                'attr' => $officialCompanyDataAttributes(),
            'required' => false,
            ])

            ->add('numeroSiret', TextType::class, [
                'label' => 'Numero siret',
                'attr' => $officialCompanyDataAttributes(),
            'required' => false,
            ])
            ->add('siren', TextType::class, [
                'label' => 'Numéro SIREN',
                'attr' => $officialCompanyDataAttributes([
                    'maxlength' => 9,
                ]),
                'required' => false,
            ])
            ->add('formeJuridique', TextType::class, [
                'label' => 'Forme juridique',
                'attr' => $officialCompanyDataAttributes([
                    'maxlength' => 120,
                ]),
                'required' => false,
            ])
            ->add('codeApeNaf', TextType::class, [
                'label' => 'Code APE / NAF',
                'attr' => $officialCompanyDataAttributes([
                    'maxlength' => 10,
                ]),
                'required' => false,
            ])
            ->add('numeroTvaIntracommunautaire', TextType::class, [
                'label' => 'TVA intracommunautaire',
                'attr' => $officialCompanyDataAttributes([
                    'maxlength' => 30,
                ]),
                'required' => false,
            ])
            ->add('adresse', TextType::class, [
                'label' => 'Adresse postale',
                'attr' => $officialCompanyDataAttributes(),
            'required' => false,
            ])
            ->add('codePostal', TextType::class, [
                'label' => 'Code postal',
                'attr' => $officialCompanyDataAttributes([
                    'maxlength' => 10,
                ]),
                'required' => false,
            ])
            ->add('ville', TextType::class, [
                'label' => 'Ville',
                'attr' => $officialCompanyDataAttributes(),
                'required' => false,
            ])
            ->add('codeZone', EntityType::class, [
                'class' => Zone::class,
                'choice_label' => 'nom',
                'placeholder' => 'Sélectionnez une zone',
                'label' => 'Zone Géographique',
                'attr' => [
                    'class' => 'form-control',
                ],
            ])
            ->add('pays', TextType::class, [
                'attr' => $officialCompanyDataAttributes(),
            ])

            
            ->add('quotas', EntityType::class, [
            'label' => 'Quota',
                'class' => Quota::class,
                'choice_label' => 'nom',
            'attr' => [
                'class' => 'form-control-lg',
            ],
            'required' => false,
            ])
            // ->add('roles', ChoiceType::class, [
            //     'label' => 'Rôle',
            //     'choices'  => [
            //         'Administrateur' => 'ROLE_ADMIN',
            //         'Utilisateur' => 'ROLE_USER',
            //         'Super Administrateur' => 'ROLE_SUPER_ADMIN',
            //         'Commercial' => 'ROLE_COMMERCIAL',
            //     ],
            //     'expanded' => true, // Affiche des cases à cocher
            //     'multiple' => true, // Permet de sélectionner plusieurs rôles
            //     'required' => true,

            // ])

        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'protect_official_company_data' => false,
            'commercial_modules' => false,
        ]);
        $resolver->setAllowedTypes('protect_official_company_data', 'bool');
        $resolver->setAllowedTypes('commercial_modules', 'bool');
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['protect_official_company_data'] = $options['protect_official_company_data'];
    }
}
