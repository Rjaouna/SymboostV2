<?php
namespace App\Form;

use App\Entity\ShippingAddress;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ShippingAddressType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('fullAddress', TextareaType::class, ['label' => 'Adresse de livraison complète', 'data' => $builder->getData()?->text() ?? '', 'help' => 'Indiquez la rue, le code postal, la ville et le pays.', 'attr' => ['autocomplete' => 'shipping street-address', 'maxlength' => 1000, 'rows' => 4, 'style' => 'height: 140px']]);
    }
    public function configureOptions(OptionsResolver $resolver): void { $resolver->setDefaults(['data_class' => ShippingAddress::class, 'validation_groups' => ['shipping_simple']]); }
}
