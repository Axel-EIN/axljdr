<?php

namespace App\Form;

use App\Entity\Avantage;
use App\Entity\Competence;
use App\Entity\Objet;
use App\Entity\Personnage;
use App\Entity\FichePersonnage;
use App\Entity\Sort;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Regex;

class AdminSheetType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('personnage', EntityType::class, [
                'class' => Personnage::class,
                'choice_label' => 'nomComplet',
                'required' => true,
                'query_builder' => fn(EntityRepository $er) => $er->createQueryBuilder('p')
                    ->orderBy('p.nom', 'ASC')->addOrderBy('p.prenom', 'ASC'),
            ])
            ->add('creationExp', IntegerType::class)
            ->add('avantage1', EntityType::class, [
                'class' => Avantage::class,
                'choice_label' => 'nom',
                'placeholder' => '— Aucun —',
                'required' => false,
                'query_builder' => fn(EntityRepository $er) => $er->createQueryBuilder('a')
                    ->where('a.genre = :genre')->setParameter('genre', 'Avantage')->orderBy('a.nom', 'ASC'),
            ])
            ->add('avantage2', EntityType::class, [
                'class' => Avantage::class,
                'choice_label' => 'nom',
                'placeholder' => '— Aucun —',
                'required' => false,
                'query_builder' => fn(EntityRepository $er) => $er->createQueryBuilder('a')
                    ->where('a.genre = :genre')->setParameter('genre', 'Avantage')->orderBy('a.nom', 'ASC'),
            ])
            ->add('desavantage1', EntityType::class, [
                'class' => Avantage::class,
                'choice_label' => 'nom',
                'placeholder' => '— Aucun —',
                'required' => false,
                'query_builder' => fn(EntityRepository $er) => $er->createQueryBuilder('a')
                    ->where('a.genre = :genre')->setParameter('genre', 'Désavantage')->orderBy('a.nom', 'ASC'),
            ])
            ->add('desavantage2', EntityType::class, [
                'class' => Avantage::class,
                'choice_label' => 'nom',
                'placeholder' => '— Aucun —',
                'required' => false,
                'query_builder' => fn(EntityRepository $er) => $er->createQueryBuilder('a')
                    ->where('a.genre = :genre')->setParameter('genre', 'Désavantage')->orderBy('a.nom', 'ASC'),
            ])
            ->add('armure', EntityType::class, [
                'class' => Objet::class,
                'choice_label' => 'nom',
                'placeholder' => '— Aucune —',
                'required' => false,
                'query_builder' => fn(EntityRepository $er) => $er->createQueryBuilder('o')
                    ->where('o.categorie = :cat')->setParameter('cat', 'ARMURE')->orderBy('o.nom', 'ASC'),
            ])
            ->add('reductionModifier', IntegerType::class, ['required' => false, 'label' => 'Modificateur de réduction'])
            ->add('ndModifier', IntegerType::class, ['required' => false, 'label' => 'Modificateur de ND pour être touché'])
            ->add('dmgModifier', TextType::class, [
                'required' => false,
                'label'    => 'Modificateur de dommages (XgY)',
                'attr'     => ['placeholder' => 'ex: 1g0'],
                'constraints' => [
                    new Regex([
                        'pattern' => '/^\d+g\d+$/',
                        'message' => 'Le format doit être XgY (ex: 1g0, 2g1).',
                    ]),
                ],
            ])
            ->add('initiativeModifier', IntegerType::class, [
                'required' => false,
                'label'    => 'Modificateur d\'initiative',
            ])
            ->add('attaqueModifier', TextType::class, [
                'required' => false,
                'label'    => 'Modificateur d\'attaque (XgY)',
                'attr'     => ['placeholder' => 'ex: 1g0'],
                'constraints' => [
                    new Regex([
                        'pattern' => '/^\d+g\d+$/',
                        'message' => 'Le format doit être XgY (ex: 1g0, 2g1).',
                    ]),
                ],
            ])
            ->add('honneur', NumberType::class, ['required' => false, 'scale' => 1, 'attr' => ['min' => 0, 'max' => 10, 'step' => 0.1]])
            ->add('gloire', NumberType::class, ['required' => false, 'scale' => 1, 'attr' => ['min' => 0, 'max' => 10, 'step' => 0.1]])
            ->add('infamie', NumberType::class, ['required' => false, 'scale' => 1, 'attr' => ['min' => 0, 'max' => 10, 'step' => 0.1]])
            ->add('souillure', NumberType::class, ['required' => false, 'scale' => 1, 'attr' => ['min' => 0, 'max' => 10, 'step' => 0.1]])
            ->add('statut', NumberType::class, ['required' => false, 'scale' => 1, 'attr' => ['min' => 0, 'max' => 10, 'step' => 0.1]])
            ->add('koku', IntegerType::class, ['required' => false, 'attr' => ['min' => 0]])
            ->add('bu', IntegerType::class, ['required' => false, 'attr' => ['min' => 0]])
            ->add('zeni', IntegerType::class, ['required' => false, 'attr' => ['min' => 0]])
            ->add('age', IntegerType::class, ['required' => false, 'attr' => ['min' => 0]])
            ->add('height', TextType::class, ['label' => 'Taille', 'required' => false, 'constraints' => [ new Length(['max' => 20]) ]])
            ->add('weight', TextType::class, ['label' => 'Poids', 'required' => false, 'constraints' => [ new Length(['max' => 20]) ]])
            ->add('hair', TextType::class, ['label' => 'Cheveux', 'required' => false, 'constraints' => [ new Length(['max' => 40]) ]])
            ->add('eyes', TextType::class, ['label' => 'Yeux', 'required' => false, 'constraints' => [ new Length(['max' => 40]) ]])
            ->add('appearance', TextareaType::class, ['label' => 'Apparence', 'required' => false, 'constraints' => [ new Length(['max' => 3000]) ]])
            ->add('notes', TextareaType::class, ['label' => 'Notes', 'required' => false, 'constraints' => [ new Length(['max' => 3000]) ]])
            ->add('locX', MapCoordinateType::class, [
                'label' => 'Coord. % hori. position libre',
                'help' => 'PJ vivants seulement. Prioritaire sur le lieu de la dernière scène.',
            ])
            ->add('locY', MapCoordinateType::class, [
                'label' => 'Coord. % vert. position libre',
                'help' => 'Effacée quand le personnage participe à une scène plus récente, dont le lieu est placé sur la carte.',
            ])
            ->add('constitution', IntegerType::class)
            ->add('volonte', IntegerType::class)
            ->add('reflexes', IntegerType::class)
            ->add('intuition', IntegerType::class)
            ->add('agilite', IntegerType::class)
            ->add('intelligence', IntegerType::class)
            ->add('forceStat', IntegerType::class)
            ->add('perception', IntegerType::class)
            ->add('vide', IntegerType::class)
            ->add('inventoryItems', EntityType::class, [
                'class' => Objet::class,
                'choice_label' => 'nom',
                'multiple' => true,
                'required' => false,
                'query_builder' => fn(EntityRepository $er) => $er->createQueryBuilder('o')->orderBy('o.nom', 'ASC'),
            ])
            ->add('knownSpells', EntityType::class, [
                'class' => Sort::class,
                'label' => 'Sorts, kihos et tatouages connus (Ctrl + clic pour en sélectionner plusieurs)',
                'choice_label' => fn(Sort $spell) => $spell->getNom() . ($spell->getNiveau() !== null ? ' (' . $spell->getNiveau() . ')' : ''),
                'group_by' => fn(Sort $spell) => match ($spell->getCategorie()) {
                    'KIHO' => 'Kiho ' . $spell->getAnneau(),
                    'TATOUAGE' => 'Tatouages',
                    default => $spell->getAnneau(),
                },
                'multiple' => true,
                'required' => false,
                'attr' => ['size' => 20],
                'query_builder' => fn(EntityRepository $er) => $er->createQueryBuilder('s')
                    ->where('s.categorie IN (:categories)')->setParameter('categories', ['MAGIE', 'KIHO', 'TATOUAGE'])
                    ->orderBy('s.categorie', 'ASC')->addOrderBy('s.anneau', 'ASC')->addOrderBy('s.niveau', 'ASC')->addOrderBy('s.nom', 'ASC'),
            ])
        ;

        $skillOptions = [
            'class' => Competence::class,
            'choice_label' => 'nom',
            'group_by' => 'categorie',
            'placeholder' => '— Aucune —',
            'required' => false,
        ];
        $valueOptions = [
            'placeholder' => '—',
            'required' => false,
            'choices' => array_combine(range(1, 10), range(1, 10)),
        ];

        $dojoSkillOptions = [
            'required' => false,
            'placeholder' => false,
            'choices' => ['Non' => 0, 'Offerte (1pt)' => 1, 'Offerte (2pts)' => 2],
            'label' => 'École',
        ];

        for ($i = 1; $i <= FichePersonnage::SKILL_SLOTS; $i++) {
            $builder
                ->add('competence' . $i, EntityType::class, $skillOptions)
                ->add('valeur' . $i, ChoiceType::class, $valueOptions)
                ->add('specialisations' . $i, HiddenType::class, ['required' => false])
                ->add('compEcole' . $i, ChoiceType::class, $dojoSkillOptions)
                ->add('speEcole' . $i, HiddenType::class, ['required' => false]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => FichePersonnage::class,
        ]);
    }
}
