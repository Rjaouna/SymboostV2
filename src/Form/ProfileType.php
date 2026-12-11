<?php
// src/Form/ProfileType.php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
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
	}

	public function configureOptions(OptionsResolver $resolver)
	{
		$resolver->setDefaults([
			'data_class' => User::class,
			'company_locked' => true,
		]);
		$resolver->setAllowedTypes('company_locked', 'bool');
	}
}
