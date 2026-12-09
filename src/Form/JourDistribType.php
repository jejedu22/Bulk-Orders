<?php

namespace App\Form;

use App\Entity\JourDistrib;
use App\Entity\Product;
use App\Repository\ProductRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Translation\Translator; 

class JourDistribType extends AbstractType
{

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('closed', CheckboxType::class, [
            'label' => 'jour_distrib.form.closed',
            'required' => false,
        ]);
        $productsOptions = [
            'class' => Product::class,
            'choice_label' => function (?Product $product = null) {
                return $product->getNom() . " - " . $product->getConditionnement() . $product->getUnit();
            },
            'choice_value' => 'id',
            // Produits regroupés par catégorie, dans l'ordre des catégories
            'query_builder' => function (ProductRepository $repository) {
                return $repository->createQueryBuilder('p')
                    ->leftJoin('p.category', 'c')
                    ->addSelect('CASE WHEN c.id IS NULL THEN 1 ELSE 0 END AS HIDDEN sansCategorie')
                    ->orderBy('sansCategorie', \SortDirection::Ascending)
                    ->addOrderBy('c.position', \SortDirection::Ascending)
                    ->addOrderBy('c.nom', \SortDirection::Ascending)
                    ->addOrderBy('p.nom', \SortDirection::Ascending);
            },
            'group_by' => function (Product $product) {
                return $product->getCategory() ? $product->getCategory()->getNom() : 'Sans catégorie';
            },
            'multiple' => true,
            'expanded' => true,
            'label' => 'jour_distrib.form.products',
        ];
        if (!$options['edit']) {
            // À la création, tous les produits sont proposés par défaut
            $productsOptions['choice_attr'] = function($val, $key, $index) {
                return array('checked' => true);
            };
        }
        $builder->add('products', EntityType::class, $productsOptions);

        $builder
            ->add('date', DateType::class, [
                'label' => 'jour_distrib.form.date_limite',
                'help' => 'Les commandes sont acceptées jusqu\'à 23 h 59 ce jour-là.',
                'widget' => 'single_text',
                // 'attr' => ['class' => 'ui-datepicker'],
                // 'format' => 'dd/MM/yyyy',
                // 'html5' => false,
                // 'model_timezone' => 'Europe/Paris',
            ])
            ->add('datelivraison', DateType::class, [
                'label' => 'jour_distrib.form.date_livraison',
                'widget' => 'single_text',
                'required' => false,
                // 'attr' => ['class' => 'ui-datepicker'],
                // 'format' => 'dd/MM/yyyy',
                // 'html5' => false,
                // 'model_timezone' => 'Europe/Paris',
            ])
            ->add('total', NumberType::class,[
                'label' => 'jour_distrib.form.poid_commande'
            ])
            ->add('limite', CheckboxType::class,[
                'label' => 'jour_distrib.form.limite',
                'required' => false,
            ])
            // Plafonds par adhérent : toutes les commandes d'un même adhérent sur la vente sont additionnées
            ->add('maxMontantParAdherent', MoneyType::class, [
                'label' => 'Montant maximum par adhérent',
                'required' => false,
                'help' => 'Vide : pas de limite. Calculé sur le prix initial des produits, celui affiché à la commande.',
                'constraints' => [new Positive(message: 'Le montant maximum doit être supérieur à 0.')],
            ])
            ->add('maxPoidsParAdherent', NumberType::class, [
                'label' => 'Poids maximum par adhérent (kg)',
                'required' => false,
                'html5' => true,
                'scale' => 3,
                'attr' => ['step' => 'any', 'min' => 0],
                'help' => 'Vide : pas de limite. Conditionnement × quantité, comme le poids total de la vente.',
                'constraints' => [new Positive(message: 'Le poids maximum doit être supérieur à 0.')],
            ])
            ->add('lieu', TextType::class, [
                'label' => 'Lieu de la distribution',
                'required' => false,
                'attr' => ['placeholder' => 'Salle des fêtes, 3 rue du Moulin'],
                'help' => 'Indiqué aux clients avec leur créneau de retrait, et aux bénévoles.',
            ])
            ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => JourDistrib::class,
            'edit' => false,
        ]);
    }
}
