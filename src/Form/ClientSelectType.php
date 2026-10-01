<?php

namespace App\Form;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ClientSelectType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder
			->add('client', EntityType::class, [
				'class' => User::class,
				'choice_label' => static function (User $client): string {
					$company = trim((string) $client->getNomSociete());
					$responsible = trim((string) $client->getNomResponsable());
					$name = $company !== '' ? $company : $responsible;
					$details = array_filter([
						$responsible !== '' && strcasecmp($responsible, $name) !== 0 ? $responsible : null,
						$client->getCodeClient(),
					]);

					return $details === [] ? $name : sprintf('%s - %s', $name, implode(' - ', $details));
				},
				'placeholder' => 'Sélectionnez un client',
				'label' => false,
				'required' => true,
				'query_builder' => static fn (UserRepository $userRepository) => $userRepository->createSelectableClientQueryBuilder(),
			]);
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults([]);
	}
}
