<?php

namespace App\Form;

use App\Entity\Lieu;
use App\Entity\Clan;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use App\Validator\ImageFile;
use Symfony\Component\Validator\Constraints\All;

class AdminLocationType extends AbstractType
{
  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    $types = array_keys(Lieu::TYPE_ICONS);
    $location = $builder->getData();

    $builder
      ->add('nom', TextType::class)
      ->add('surnom', TextType::class, [ 'required' => false ])
      ->add('icone', FileType::class, [
        'mapped' => false, 'data_class' => null, 'required' => false,
        'constraints' => [new ImageFile()],
      ])
      ->add('image', FileType::class, [
        'mapped' => false, 'data_class' => null, 'required' => false,
        'constraints' => [new ImageFile()],
      ])
      ->add('gallery', FileType::class, [
        'mapped' => false, 'data_class' => null, 'required' => false, 'multiple' => true,
        'label' => 'Ajouter des images au carrousel',
        'constraints' => [new All([new ImageFile()])],
      ])
      ->add('type', ChoiceType::class, [
        'placeholder' => 'Pas de type défini',
        'required' => false,
        'choices'  => array_combine($types, $types),
      ])
      ->add('planMap', FileType::class, [
        'mapped' => false,
        'data_class' => null,
        'required' => false,
        'label' => 'Plan intérieur',
        'constraints' => [new ImageFile()],
      ])
      ->add('surroundingsMap', FileType::class, [
        'mapped' => false,
        'data_class' => null,
        'required' => false,
        'label' => 'Plan des alentours',
        'constraints' => [new ImageFile()],
      ])
      ->add('exteriorMap', FileType::class, [
        'mapped' => false,
        'data_class' => null,
        'required' => false,
        'label' => 'Plan extérieur',
        'constraints' => [new ImageFile()],
      ])
      ->add('parent', EntityType::class, [
        'class' => Lieu::class,
        'label' => 'Se trouve dans',
        'choice_label' => 'nom',
        'group_by' => fn (Lieu $choice) => $choice->getType() ?? 'Sans type',
        'query_builder' => fn ($repository) => $repository->createQueryBuilder('l')->orderBy('l.nom', 'ASC'),
        'choice_filter' => fn (?Lieu $choice) => $choice === null || !$location instanceof Lieu || ($choice !== $location && !in_array($location, $choice->getAncestors(), true)),
        'placeholder' => 'Aucun lieu',
        'required' => false,
      ])
      ->add('description', TextareaType::class, array('required' => false))
      ->add('planDesc', TextareaType::class, [
        'label' => 'Description du plan',
        'required' => false,
      ])
      ->add('surroundingsDesc', TextareaType::class, [
        'label' => 'Description des alentours',
        'required' => false,
      ])
      ->add('exteriorDesc', TextareaType::class, [
        'label' => "Description de l'extérieur",
        'required' => false,
      ])
      ->add('locX', MapCoordinateType::class, ['label' => 'Coord. % hori. carte'])
      ->add('locY', MapCoordinateType::class, ['label' => 'Coord. % vert. carte'])
      ->add('zoom', NumberType::class, [
        'scale' => 2,
        'attr' => ['min' => 0.25, 'max' => 2, 'step' => '.05'],
        'label' => 'Zoom carte (0,25 à 2)',
        'required' => false,
      ])
      ->add('regionDesc', TextareaType::class, [
        'label' => 'Description de la région',
        'required' => false,
      ])
      ->add('population', NumberType::class, array(
        'label' => 'Population',
        'required' => false,
      ))
      ->add('clan', EntityType::class, [
        'class' => Clan::class,
        'choice_label' => 'nom',
        'placeholder' => 'Non défini',
        'required' => false
      ])
    ;

    foreach (['surroundings', 'exterior', 'plan'] as $plan) {
      $builder
        ->add($plan . 'Fit', ChoiceType::class, [
          'label' => "Affichage à l'arrivée",
          'choices' => ['Remplir le cadre' => false, 'Image entière' => true],
          'expanded' => true,
          'label_attr' => ['class' => 'radio-inline'],
        ])
        ->add($plan . 'Zoomable', CheckboxType::class, [
          'label' => 'Zoom autorisé',
          'required' => false,
        ]);
    }

    PublishableFields::add($builder);
  }

  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefaults([
      'data_class' => Lieu::class,
    ]);
  }
}
