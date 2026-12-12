<?php

namespace App\Form;

use App\Entity\Ambience;
use App\Entity\Lieu;
use App\Entity\Personnage;
use App\Entity\Stage;
use App\Repository\PersonnageRepository;
use App\Validator\ImageFile;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AdminStageType extends AbstractType
{
  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    $builder
      ->add('title', TextType::class, ['label' => 'Titre'])
      ->add('image', FileType::class, [
        'mapped' => false,
        'data_class' => null,
        'required' => false,
        'constraints' => [new ImageFile()],
      ])
      ->add('location', EntityType::class, [
        'class' => Lieu::class,
        'label' => 'Lieu lié',
        'choice_label' => 'nom',
        'group_by' => fn (Lieu $choice) => $choice->getType() ?? 'Sans type',
        'query_builder' => fn ($repository) => $repository->createQueryBuilder('l')->orderBy('l.nom', 'ASC'),
        'placeholder' => 'Aucun lieu',
        'required' => false,
      ])
      ->add('characters', EntityType::class, [
        'class' => Personnage::class,
        'label' => 'Participants',
        'choice_label' => 'nomComplet',
        'group_by' => fn (Personnage $character) => $character->getEstPj() ? 'PJs' : 'PNJs',
        'multiple' => true,
        'expanded' => true,
        'block_prefix' => 'check_list',
        'required' => false,
        'query_builder' => fn (PersonnageRepository $repository) => $repository->createCastQueryBuilder(),
      ])
      ->add('timeOfDay', ChoiceType::class, [
        'label' => 'Moment de la journée',
        'choices' => array_flip(Ambience::TIMES),
        'placeholder' => 'Aucun',
        'required' => false,
      ])
      ->add('weather', ChoiceType::class, [
        'label' => 'Météo',
        'choices' => array_flip(Ambience::WEATHERS),
        'placeholder' => 'Aucune',
        'required' => false,
      ])
    ;
  }

  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefaults([
      'data_class' => Stage::class,
    ]);
  }
}
