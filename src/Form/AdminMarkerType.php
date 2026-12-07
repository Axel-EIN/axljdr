<?php

namespace App\Form;

use App\Entity\Lieu;
use App\Entity\PlanMarker;
use App\Validator\ImageFile;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Twig\Environment;

class AdminMarkerType extends AbstractType
{
  private Environment $twig;

  public function __construct(Environment $twig)
  {
    $this->twig = $twig;
  }

  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    $coordinate = [
      'scale' => 2,
      'attr' => ['min' => 0, 'max' => 100, 'step' => '.01'],
    ];

    $builder
      ->add('x', NumberType::class, $coordinate + ['label' => 'Horizontale (%)'])
      ->add('y', NumberType::class, $coordinate + ['label' => 'Verticale (%)'])
      ->add('label', TextType::class, [
        'label' => 'Repère',
        'required' => false,
        'attr' => ['maxlength' => 8],
      ])
      ->add('color', ChoiceType::class, [
        'label' => 'Couleur',
        'choices' => array_flip(PlanMarker::COLORS),
        'expanded' => true,
        'label_html' => true,
        'choice_label' => fn ($choice, $key, $value) => $this->twig->render('parts/plan-marker.html.twig', ['marker' => ['color' => $value, 'label' => 'A'], 'variant' => 'static']) . ' ' . $key,
        'choice_attr' => fn () => ['class' => 'sr-only'],
        'attr' => ['class' => 'plan-marker-colors'],
      ])
      ->add('title', TextType::class, ['label' => 'Titre'])
      ->add('text', TextareaType::class, [
        'label' => 'Description',
        'required' => false,
      ])
      ->add('image', FileType::class, [
        'label' => 'Image',
        'mapped' => false,
        'required' => false,
        'constraints' => [new ImageFile()],
      ])
      ->add('target', EntityType::class, [
        'class' => Lieu::class,
        'label' => 'Lieu lié',
        'choice_label' => 'nom',
        'group_by' => fn (Lieu $choice) => $choice->getType() ?? 'Sans type',
        'query_builder' => fn ($repository) => $repository->createQueryBuilder('l')->orderBy('l.nom', 'ASC'),
        'placeholder' => 'Aucun : point d\'intérêt',
        'required' => false,
      ])
      ->add('position', IntegerType::class, [
        'label' => 'Ordre',
        'required' => false,
      ])
      ->add('gmOnly', CheckboxType::class, [
        'label' => 'MJ seulement',
        'help' => 'Les joueurs et les visiteurs ne voient pas ce marqueur.',
        'required' => false,
      ])
    ;

    $marker = $options['data'] ?? null;
    if ($marker instanceof PlanMarker && $marker->getImage() !== null) {
      $builder->add('removeImage', CheckboxType::class, [
        'label' => "Supprimer l'image",
        'mapped' => false,
        'required' => false,
      ]);
    }
  }

  public static function nameFor(PlanMarker $marker): string
  {
    return 'marker_' . ($marker->getId() ?? $marker->getPlan());
  }

  public function finishView(FormView $view, FormInterface $form, array $options): void
  {
    if ($options['form_id'] !== null) {
      $this->attachTo($view, $options['form_id']);
    }
  }

  private function attachTo(FormView $view, string $formId): void
  {
    foreach ($view->children as $child) {
      if ($child->children === []) {
        $child->vars['attr']['form'] = $formId;
      } else {
        $this->attachTo($child, $formId);
      }
    }
  }

  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefaults([
      'data_class' => PlanMarker::class,
      'form_id' => null,
    ]);
    $resolver->setAllowedTypes('form_id', ['null', 'string']);
  }
}
