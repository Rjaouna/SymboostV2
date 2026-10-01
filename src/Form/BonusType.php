<?php

namespace App\Form;

use App\Entity\Bonus;
use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\Length;

class BonusType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
        ->add('valeur', IntegerType::class, [
            'label' => false,
            'constraints' => [
                new NotBlank([
                    'message' => 'La valeur ne peut pas être vide.',
                ]),
                new Range([
                    'min' => 10,
                    'max' => 500,
                    'notInRangeMessage' => 'La valeur doit être comprise entre {{ min }} et {{ max }}.',
                ]),
            ],
            'attr' => [
                'min' => 10,
                'max' => 500,
                'step' => 1,
                'placeholder' => 'Entrez la valeur de bonus',
            ],
        ])
            ->add('motif', TextType::class, [
                'label' => false,
                'constraints' => [
                    new NotBlank([
                        'message' => 'Le motif est obligatoire.',
                    ]),
                    new Length([
                        'max' => 255,
                        'maxMessage' => 'Le motif ne peut pas dépasser {{ limit }} caractères.',
                    ]),
                ],
                'attr' => [
                    'placeholder' => 'Entrez le motif',
                ],
            ])
            ->add('user', EntityType::class, [
                'label' => false,
                'class' => User::class,
                'choice_label' => static function (User $reseller): string {
                    $company = trim((string) $reseller->getNomSociete());
                    $responsible = trim((string) $reseller->getNomResponsable());
                    $name = '' !== $company ? $company : $responsible;
                    $details = array_filter([
                        '' !== $responsible && 0 !== strcasecmp($responsible, $name) ? $responsible : null,
                        $reseller->getCodeClient(),
                    ]);

                    return [] === $details ? $name : sprintf('%s - %s', $name, implode(' - ', $details));
                },
                'placeholder' => 'Sélectionnez un revendeur',
                'query_builder' => static fn (UserRepository $userRepository) => $userRepository->createResellerQueryBuilder(),
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Bonus::class,
        ]);
    }
}
