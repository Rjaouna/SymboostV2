<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

final class RegistrationSiretFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('siret', TextType::class, [
            'label' => 'Numéro SIRET',
            'data' => $options['siret'],
            'attr' => [
                'autocomplete' => 'off',
                'inputmode' => 'numeric',
                'maxlength' => 14,
                'placeholder' => '000 000 000 00000',
            ],
            'constraints' => [
                new NotBlank(message: 'Renseignez le numéro SIRET de votre établissement.'),
                new Regex(pattern: '/^\d{14}$/', message: 'Le numéro SIRET doit contenir exactement 14 chiffres.'),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'siret' => null,
        ]);
        $resolver->setAllowedTypes('siret', ['null', 'string']);
    }
}
