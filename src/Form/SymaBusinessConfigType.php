<?php

namespace App\Form;

use App\Entity\SymaBusinessConfig;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;

class SymaBusinessConfigType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('logoFile', FileType::class, [
                'label' => 'Nouveau logo',
                'mapped' => false,
                'required' => false,
                'help' => 'PNG, JPG ou WebP, 5 Mo maximum.',
                'attr' => [
                    'accept' => 'image/png,image/jpeg,image/webp',
                ],
                'constraints' => [
                    new Image([
                        'maxSize' => '5M',
                        'mimeTypes' => ['image/png', 'image/jpeg', 'image/webp'],
                        'mimeTypesMessage' => 'Choisissez une image PNG, JPG ou WebP.',
                        'maxSizeMessage' => 'Le logo ne doit pas dépasser 5 Mo.',
                    ]),
                ],
            ])
            ->add('nomDuResponsable', TextType::class, [
                'label' => false, // Retire le label
                'attr' => ['placeholder' => 'Nom du responsable'], // Ajoute le placeholder
            ])
            ->add('email', TextType::class, [
                'label' => false,
                'attr' => ['placeholder' => 'Adresse e-mail'],
            ])
            ->add('numeroDeTelephone', TextType::class, [
                'label' => false,
                'attr' => ['placeholder' => 'Numéro de téléphone'],
            ])
            ->add('numeroDeFixe', TextType::class, [
                'label' => false,
                'attr' => ['placeholder' => 'Numéro de fixe'],
            ])
            ->add('raisonSociale', TextType::class, [
                'label' => false,
                'attr' => ['placeholder' => 'Raison sociale'],
            ])
            ->add('adresse', TextType::class, [
                'label' => false,
                'required' => false,
                'attr' => ['placeholder' => 'Adresse du siège'],
            ])
            ->add('numeroDeRegistre', TextType::class, [
                'label' => false,
                'attr' => ['placeholder' => 'Numéro de registre'],
            ])
            ->add('formeJuridique', TextType::class, [
                'label' => false,
                'attr' => ['placeholder' => 'Forme juridique'],
            ])
            ->add('codeApeNaf', TextType::class, [
                'label' => false,
                'attr' => ['placeholder' => 'Code APE/NAF'],
            ])
            ->add('capitalSocial', TextType::class, [
                'label' => false,
                'attr' => ['placeholder' => 'Capital social'],
            ])
            ->add('numeroDeTvaIntracommunautaire', TextType::class, [
                'label' => false,
                'attr' => ['placeholder' => 'Numéro de TVA intracommunautaire'],
            ])
            ->add('numeroSiret', TextType::class, [
                'label' => false,
                'attr' => ['placeholder' => 'Numéro SIRET'],
            ])
            ->add('prefixeFacture', TextType::class, [
                'label' => false,
                'attr' => ['placeholder' => 'Préfixe facture (ex. SB)'],
                'constraints' => [new Length(max: 16), new Regex(pattern: '/^[A-Za-z0-9]+$/', message: 'Le préfixe ne peut contenir que des lettres et des chiffres.')],
            ])
            ->add('prefixeAvoir', TextType::class, [
                'label' => false,
                'attr' => ['placeholder' => 'Préfixe avoir (ex. AV)'],
                'constraints' => [new Length(max: 16), new Regex(pattern: '/^[A-Za-z0-9]+$/', message: 'Le préfixe ne peut contenir que des lettres et des chiffres.')],
            ])
            ->add('formatDateFacture', ChoiceType::class, [
                'label' => false,
                'choices' => ['Jour mois année (07102026)' => 'DDMMYYYY', 'Année mois jour (20261007)' => 'YYYYMMDD'],
            ])
            ->add('longueurCompteurFacture', IntegerType::class, [
                'label' => false,
                'attr' => ['min' => 3, 'max' => 9],
                'constraints' => [new Range(min: 3, max: 9)],
            ])
            ->add('formatNomFichierFacture', TextType::class, [
                'label' => false,
                'attr' => ['placeholder' => '{type}_{reference}_{client}'],
                'constraints' => [new Length(max: 120), new Regex(pattern: '/^[A-Za-z0-9 _{}-]+$/', message: 'Le modèle de fichier contient des caractères non autorisés.')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SymaBusinessConfig::class,
        ]);
    }
}
