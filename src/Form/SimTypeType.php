<?php

namespace App\Form;

use App\Entity\SimType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SimTypeType extends AbstractType
{
    public function __construct(private readonly \App\Repository\QuotaRepository $quotas) {}
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('imageFile', FileType::class, [
                'label' => 'Importer un visuel', 'mapped' => false, 'required' => false,
                'help' => 'PNG, JPG ou WebP · 5 Mo maximum · 6 000 pixels par côté maximum.',
                'attr' => ['accept' => 'image/png,image/jpeg,image/webp', 'data-image-preview-target' => 'input', 'data-action' => 'change->image-preview#choose'],
                'constraints' => [new Image([
                    'maxSize' => '5M', 'maxWidth' => 6000, 'maxHeight' => 6000,
                    'mimeTypes' => ['image/png', 'image/jpeg', 'image/webp'],
                    'mimeTypesMessage' => 'Choisissez une image PNG, JPG ou WebP.',
                    'maxSizeMessage' => 'Le visuel ne doit pas dépasser 5 Mo.',
                ])],
            ])
            ->add('removeImage', CheckboxType::class, [
                'label' => 'Revenir au visuel SYM Boost', 'mapped' => false, 'required' => false,
                'attr' => ['data-image-preview-target' => 'remove', 'data-action' => 'change->image-preview#restore'],
            ])
        ->add('nom', TextType::class, [
            'label' => false,
            'constraints' => [new \Symfony\Component\Validator\Constraints\NotBlank(), new \Symfony\Component\Validator\Constraints\Length(max: 50)],
            'attr' => [
                'placeholder' => 'Nom de la carte',
            ],
        ])
            ->add('prix', TextType::class, [
                'label' => false,
                'constraints' => [new \Symfony\Component\Validator\Constraints\NotBlank(), new \Symfony\Component\Validator\Constraints\Regex('/^\d{1,7}(?:[.,]\d{1,2})?$/D')],
                'attr' => [],
            ])
            ->add('quotaSimOffertes', IntegerType::class, [
                'label' => false,
                'required' => false,
                'help' => 'Pour les cartes offertes uniquement.',
                'attr' => [
                    'placeholder' => '* Nombre maximum de chapelets offerts',
                ],
            ])
        ;
        $builder->add('giftOnly', CheckboxType::class, [
            'label' => 'Réservé aux cadeaux', 'required' => false,
            'attr' => ['data-sim-type-settings-target' => 'giftOnly', 'data-action' => 'change->sim-type-settings#update'],
        ]);
        foreach ($this->quotas->findBy([], ['nom' => 'ASC']) as $quota) {
            $key = 'limit_'.$quota->getId();
            $builder->add($key, IntegerType::class, ['mapped' => false, 'label' => $quota->getNom(),
                'data' => $options['data']?->limitFor($quota)?->getChapelets() ?? 0,
                'help' => 'Réduction du profil : '.str_replace('.', ',', $quota->getDiscountPercentage()).' %',
                'attr' => ['min' => 0, 'max' => 1000000],
                'constraints' => [new \Symfony\Component\Validator\Constraints\NotNull(), new \Symfony\Component\Validator\Constraints\Range(min: 0, max: 1000000)]]);
            $builder->get($key)->setAttribute('quota_profile', $quota);
        }
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            if (!is_array($data) || !is_string($data['giftOnly'] ?? null)) { return; }

            // Ignore hidden quota fields, including stale or forged submitted values.
            foreach ($event->getForm() as $name => $field) {
                if (str_starts_with($name, 'limit_')) {
                    $event->getForm()->add($name, IntegerType::class, array_replace($field->getConfig()->getOptions(), ['disabled' => true]));
                }
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SimType::class,
        ]);
    }
}
