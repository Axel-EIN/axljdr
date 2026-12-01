<?php

namespace App\Form;

use App\Entity\Lieu;
use App\Entity\PlanMarker;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AdminMarkerType extends AbstractType
{
  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    $coordinate = [
      'scale' => 2,
      'attr' => ['min' => 0, 'max' => 100, 'step' => '.01'],
    ];

    $builder
      ->add('plan', ChoiceType::class, [
        'label' => 'Plan',
        'choices' => array_flip(PlanMarker::PLANS),
      ])
      ->add('x', NumberType::class, $coordinate + ['label' => 'Position horizontale (%)'])
      ->add('y', NumberType::class, $coordinate + ['label' => 'Position verticale (%)'])
      ->add('label', TextType::class, [
        'label' => 'Repère (numéro ou lettre)',
        'required' => false,
        'attr' => ['maxlength' => 8],
      ])
      ->add('title', TextType::class, ['label' => 'Titre'])
      ->add('text', TextareaType::class, [
        'label' => 'Description',
        'required' => false,
      ])
      ->add('target', EntityType::class, [
        'class' => Lieu::class,
        'label' => 'Lien vers un lieu',
        'choice_label' => 'nom',
        'group_by' => fn (Lieu $choice) => $choice->getType() ?? 'Sans type',
        'query_builder' => fn ($repository) => $repository->createQueryBuilder('l')->orderBy('l.nom', 'ASC'),
        'placeholder' => 'Aucun lien',
        'required' => false,
      ])
      ->add('position', IntegerType::class, [
        'label' => 'Ordre dans la légende',
        'required' => false,
      ])
    ;
  }

  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefaults([
      'data_class' => PlanMarker::class,
    ]);
  }
}
