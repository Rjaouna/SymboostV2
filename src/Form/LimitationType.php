<?php

namespace App\Form;

use App\Entity\Limitation;
use App\Entity\SimType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\{IntegerType, NumberType};
use Symfony\Component\Validator\Constraints as Assert;

class LimitationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('typeCarte', EntityType::class, [
                'constraints' => [new Assert\NotNull()],
                'class' => SimType::class,
                'choice_label' => 'nom',
                'placeholder' => 'Sélectionnez un type de carte',
                'attr' => [
                    'class' => 'form-control',
                    'data-mdb-input-init' => true, // Si vous utilisez MDB (Material Design Bootstrap)
                ],
                'label' => false, // Vous gérez le label avec un `form-label` personnalisé
            ])
            ->add('limite', IntegerType::class, [
                'mapped' => false, 'data' => $options['data']->getLimite(),
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: 1, max: 1000000000)],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Entrez la limite',
                    'data-mdb-input-init' => true, // Initialisation pour MDB
                ],
                'label' => false, // Vous gérez le label avec un `form-label` personnalisé
            ])
            ->add('prix', NumberType::class, [
                'mapped' => false, 'data' => $options['data']->getPrix(), 'scale' => 2,
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: 0, max: 9999999.99)],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Entrez le prix',
                    'data-mdb-input-init' => true, // Initialisation pour MDB
                ],
                'label' => false, // Vous gérez le label avec un `form-label` personnalisé
            ]);
    }


    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Limitation::class,
        ]);
    }
}
