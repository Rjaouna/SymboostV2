<?php

namespace App\Form;

use App\Entity\ShippingAddress;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{CheckboxType, CountryType, TelType, TextType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ShippingAddressType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('label', TextType::class, ['label' => 'Nom de l’adresse', 'attr' => ['maxlength' => 80, 'placeholder' => 'Boutique, dépôt…']])
            ->add('recipient', TextType::class, ['label' => 'Destinataire', 'attr' => ['autocomplete' => 'shipping name', 'maxlength' => 180]])
            ->add('addressLine1', TextType::class, ['label' => 'Adresse', 'attr' => ['autocomplete' => 'shipping address-line1', 'maxlength' => 255]])
            ->add('addressLine2', TextType::class, ['label' => 'Complément d’adresse', 'required' => false, 'attr' => ['autocomplete' => 'shipping address-line2', 'maxlength' => 255]])
            ->add('postalCode', TextType::class, ['label' => 'Code postal', 'attr' => ['autocomplete' => 'shipping postal-code', 'maxlength' => 20]])
            ->add('city', TextType::class, ['label' => 'Ville', 'attr' => ['autocomplete' => 'shipping address-level2', 'maxlength' => 120]])
            ->add('countryCode', CountryType::class, ['label' => 'Pays', 'choice_translation_locale' => 'fr', 'preferred_choices' => ['FR', 'BE'], 'attr' => ['autocomplete' => 'shipping country']])
            ->add('phone', TelType::class, ['label' => 'Téléphone de livraison', 'required' => false, 'attr' => ['autocomplete' => 'shipping tel', 'maxlength' => 40]])
            ->add('isDefault', CheckboxType::class, ['label' => 'Utiliser par défaut pour mes prochaines commandes', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void { $resolver->setDefaults(['data_class' => ShippingAddress::class]); }
}
