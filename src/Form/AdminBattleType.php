<?php

namespace App\Form;

use App\Entity\Battle;
use App\Entity\Personnage;
use App\Entity\Scene;
use App\Repository\PersonnageRepository;
use App\Validator\ImageFile;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AdminBattleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $personnages = [
            'class' => Personnage::class,
            'mapped' => false,
            'multiple' => true,
            'expanded' => true,
            'block_prefix' => 'check_list',
            'required' => false,
            'choice_label' => fn(Personnage $personnage) => $personnage->getNomComplet() . ($personnage->getFichePersonnage() ? '' : ' (sans fiche)'),
            'group_by' => fn(Personnage $personnage) => $personnage->getEstPj() ? 'PJs' : 'PNJs',
            'query_builder' => fn(PersonnageRepository $repository) => $repository->createCastQueryBuilder(),
        ];

        $builder
            ->add('title', TextType::class, [
                'label' => 'Titre',
            ])
            ->add('scene', EntityType::class, [
                'label' => "Scène de l'épisode",
                'class' => Scene::class,
                'required' => false,
                'placeholder' => 'Aucune scène',
                'choice_label' => fn(Scene $scene) => $scene->getEpisodeParent()->getTitre() . ' — ' . $scene->getTitre(),
                'query_builder' => fn(EntityRepository $er) => $er->createQueryBuilder('s')
                    ->innerJoin('s.episodeParent', 'e')->addSelect('e')
                    ->orderBy('e.numeroSaison', 'DESC')
                    ->addOrderBy('s.numero', 'ASC'),
            ])
            ->add('playMode', ChoiceType::class, [
                'label' => 'Mode de combat',
                'choices' => array_flip(Battle::PLAY_LABELS),
                'help' => 'Rapide : postures, tours et dégâts saisis par le MJ. Complet : les joueurs choisissent actions et cibles.',
            ])
            ->add('mode', ChoiceType::class, [
                'label' => 'Jets (mode complet)',
                'choices' => array_flip(Battle::MODE_LABELS),
            ])
            ->add('sideA', EntityType::class, ['label' => 'Camp A'] + $personnages)
            ->add('sideB', EntityType::class, ['label' => 'Camp B'] + $personnages)
            ->add('background', FileType::class, [
                'label' => 'Image de fond',
                'required' => false,
                'mapped' => false,
                'data_class' => null,
                'constraints' => [new ImageFile()],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Battle::class,
        ]);
    }
}
