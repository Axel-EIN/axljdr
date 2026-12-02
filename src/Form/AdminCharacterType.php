<?php

namespace App\Form;

use App\Entity\Clan;
use App\Entity\Ecole;
use App\Entity\Classe;
use App\Entity\Famille;
use App\Entity\Personnage;
use App\Entity\Status;
use App\Entity\Utilisateur;
use Doctrine\DBAL\Types\BooleanType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use App\Validator\ImageFile;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;

class AdminCharacterType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('prenom', TextType::class)
            ->add('nom', TextType::class, [
                'required' => false,
            ])
            ->add('genre', ChoiceType::class, [
                'placeholder' => 'Pas de genre défini',
                'required' => false,
                'choices'  => [
                    'Homme' => 'M',
                    'Femme' => 'F'
                ],
            ])
            ->add('titres', TextType::class, [
                'required' => false,
            ])
            ->add('icone', FileType::class, [
                'mapped' => false,
                'data_class' => null,
                'required' => false,
                'constraints' => [new ImageFile()],
            ])
            ->add('illustration', FileType::class, [
                'mapped' => false,
                'data_class' => null,
                'required' => false,
                'constraints' => [new ImageFile()],
            ])
            ->add('description', TextareaType::class, [
                'required' => false,
                'empty_data' => null,
            ])
            ->add('citation', TextareaType::class, [
                'required' => false,
                'empty_data' => null,
                'attr' => ['maxlength' => PlayerCharacterType::CITATION_MAX_LENGTH],
                'constraints' => [new Length(['max' => PlayerCharacterType::CITATION_MAX_LENGTH])],
            ])
            ->add('playerNotes', TextareaType::class, [
                'label' => 'Secrets',
                'required' => false,
                'empty_data' => null,
            ])
            ->add('gmNotes', TextareaType::class, [
                'label' => 'Notes du Maître de Jeu',
                'required' => false,
                'empty_data' => null,
            ])
            ->add('estPj', CheckboxType::class, [
                'required' => false,
            ])
            ->add('status', ChoiceType::class, [
                'label' => 'Statut',
                'choices' => array_flip(Status::LABELS),
            ])
            ->add('clan', EntityType::class, [
                'class' => Clan::class,
                'choice_label' => 'nom',
                'required' => false
            ])
            ->add('famille', EntityType::class, [
                'class' => Famille::class,
                'choice_label' => 'nom',
                'group_by' => 'clan.nom',
                'placeholder' => 'Aucune famille',
                'required' => false
            ])
            ->add('classe', EntityType::class, [
                'class' => Classe::class,
                'choice_label' => 'nom',
                'required' => false
            ])
            ->add('ecole', EntityType::class, [
                'class' => Ecole::class,
                'choice_label' => 'nom',
                'group_by' => 'clan.nom',
                'required' => false
            ])
            ->add('joueur', EntityType::class, [
                'class' => Utilisateur::class,
                'choice_label' => 'pseudo',
                'placeholder' => 'PNJ / Aucun Joueur-Défini',
                'required' => false,
            ])
        ;

        PublishableFields::add($builder);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Personnage::class,
        ]);
    }
}
