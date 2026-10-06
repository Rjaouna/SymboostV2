<?php

namespace App\Form;

use App\Entity\Tournee;
use App\Entity\Commercial;
use App\Entity\Zone;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\OptionsResolver\OptionsResolver;

class TourneeType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder
			->add('commercial', EntityType::class, [
				'class' => Commercial::class,
				'choice_label' => 'nom',
				'label' => 'Commercial',
				'placeholder' => 'Sélectionner un commercial disponible',
				'query_builder' => function (EntityRepository $er) {
					return $er->createQueryBuilder('c')
						->where('c.isCommercial = true')
						->orderBy('c.nom', 'ASC');
				},
			])
			->add('zone', EntityType::class, [
				'class' => Zone::class,
				'choice_label' => 'nom',
				'label' => 'Zone Géographique',
				'placeholder' => 'Sélectionner une zone disponible',
				'query_builder' => function (EntityRepository $er) {
					return $er->createQueryBuilder('z')
						->where('z.statut IS NULL')
						->orderBy('z.nom', 'ASC');
				},

			]);
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults([
			'data_class' => Tournee::class,
		]);
	}
}
