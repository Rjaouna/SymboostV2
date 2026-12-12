<?php
// src/Form/ProfileType.php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ProfileType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options)
	{
		$builder
			->add('email', EmailType::class, [
				'disabled' => true,
			])
			->add('nomResponsable')
			->add('telephoneMobile')
			->add('nomSociete', null, ['disabled' => $options['company_locked']])
			->add('numeroSiret', null, ['disabled' => $options['company_locked']])
			->add('adresse', null, ['disabled' => $options['company_locked']])
			->add('pays', null, ['disabled' => $options['company_locked']])
			->add('ville', null, ['disabled' => $options['company_locked']]);
        if ($options['company_locked']) $builder->add('deliveryAddress', TextareaType::class, ['mapped' => false, 'required' => false, 'label' => 'Adresse de livraison complète', 'data' => $options['delivery_address'], 'constraints' => [new Length(max: 1000)], 'help' => 'Rue, code postal, ville et pays. Effacez le texte pour retirer cette adresse.', 'attr' => ['maxlength' => 1000, 'rows' => 4, 'style' => 'height: 120px', 'autocomplete' => 'shipping street-address']]);
	}

	public function configureOptions(OptionsResolver $resolver)
	{
		$resolver->setDefaults([
			'data_class' => User::class,
			'company_locked' => true,
            'delivery_address' => '',
		]);
		$resolver->setAllowedTypes('company_locked', 'bool');
	}
}
