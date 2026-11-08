<?php

namespace App\Form;

use App\Entity\Quota;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\{TextType, NumberType};
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class QuotaType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('nom', TextType::class, ['label' => 'Nom du quota', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 50)]])
            ->add('discountPercentage', NumberType::class, ['label' => 'Réduction (%)', 'input' => 'string', 'scale' => 2, 'mapped' => false, 'data' => $options['data']->getDiscountPercentage(),
                'help' => 'Appliquée aux prochaines commandes et aux échanges de bonus. Les anciennes commandes conservent leur tarif.',
                'attr' => ['min' => 0, 'max' => 100, 'step' => '0.01'],
                'constraints' => [new Assert\NotBlank(), new Assert\Range(min: 0, max: 100)]]);
    }
    public function configureOptions(OptionsResolver $resolver): void { $resolver->setDefaults(['data_class' => Quota::class]); }
}
