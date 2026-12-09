<?php

namespace App\Repository;

use App\Entity\Commande;
use App\Entity\JourDistrib;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method Commande|null find($id, $lockMode = null, $lockVersion = null)
 * @method Commande|null findOneBy(array $criteria, array $orderBy = null)
 * @method Commande[]    findAll()
 * @method Commande[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CommandeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Commande::class);
    }

    /**
     * Poids (kg) et montant (prix initial) déjà commandés par l'utilisateur sur
     * cette vente, toutes commandes confondues.
     *
     * @return array{poids: float, montant: float}
     */
    public function totauxAdherent(User $user, JourDistrib $jourDistrib): array
    {
        $totaux = $this->createQueryBuilder('c')
            ->select('COALESCE(SUM(lc.quantite * p.conditionnement), 0) AS poids, COALESCE(SUM(lc.quantite * p.prixInit), 0) AS montant')
            ->join('c.ligneCommandes', 'lc')
            ->join('lc.product', 'p')
            ->andWhere('c.user = :user')
            ->andWhere('c.jourDistrib = :jour')
            ->setParameter('user', $user)
            ->setParameter('jour', $jourDistrib)
            ->getQuery()
            ->getSingleResult();

        return ['poids' => (float) $totaux['poids'], 'montant' => (float) $totaux['montant']];
    }

    public function testLigneNonLivree( Commande $commande )
    {
        return $this->createQueryBuilder('c')
            ->select('COUNT(lc.id)')
            ->join('c.ligneCommandes','lc')
            ->andWhere('c = :cId')
            ->andWhere('lc.livree = false')
            ->setParameter('cId', $commande)
            ->getQuery()
            ->getSingleScalarResult()
            ;
    }

    // /**
    //  * @return Commande[] Returns an array of Commande objects
    //  */
    /*
    public function findByExampleField($value)
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.exampleField = :val')
            ->setParameter('val', $value)
            ->orderBy('c.id', \SortDirection::Ascending)
            ->setMaxResults(10)
            ->getQuery()
            ->getResult()
        ;
    }
    */

    /*
    public function findOneBySomeField($value): ?Commande
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.exampleField = :val')
            ->setParameter('val', $value)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
    */
}
