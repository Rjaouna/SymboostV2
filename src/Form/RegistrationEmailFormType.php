<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

final class RegistrationEmailFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('email', EmailType::class, [
            'label' => 'Adresse e-mail professionnelle',
            'attr' => [
                'autocomplete' => 'email',
                'placeholder' => 'nom@entreprise.fr',
                'inputmode' => 'email',
            ],
            'constraints' => [
                new NotBlank(message: 'Renseignez votre adresse e-mail.'),
                new Email(message: 'Renseignez une adresse e-mail valide.'),
                new Length(max: 180, maxMessage: 'L’adresse e-mail est trop longue.'),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'csrf_token_id' => 'registration_email',
        ]);
    }
}
