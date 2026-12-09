<?php

namespace App\Service;

use App\Entity\JourDistrib;
use App\Entity\User;
use App\Repository\CommandeRepository;

/**
 * Plafonds par adhérent d'une vente : poids et/ou montant maximum qu'un même
 * utilisateur peut commander, toutes ses commandes de la vente additionnées.
 * Le montant est calculé au prix initial, celui affiché à la commande.
 */
class PlafondAdherent
{
    // Tolérance des additions en virgule flottante (0,1 + 0,2…)
    private const EPSILON = 1e-6;

    private $commandeRepository;

    public function __construct(CommandeRepository $commandeRepository)
    {
        $this->commandeRepository = $commandeRepository;
    }

    /**
     * Ce que l'utilisateur peut encore commander ; null = pas de limite.
     *
     * @return array{poids: ?float, montant: ?float}
     */
    public function reste(User $user, JourDistrib $jour): array
    {
        if (!$jour->hasPlafondAdherent()) {
            return ['poids' => null, 'montant' => null];
        }
        $deja = $this->commandeRepository->totauxAdherent($user, $jour);

        return [
            'poids' => null !== $jour->getMaxPoidsParAdherent() ? max(0.0, $jour->getMaxPoidsParAdherent() - $deja['poids']) : null,
            'montant' => null !== $jour->getMaxMontantParAdherent() ? max(0.0, $jour->getMaxMontantParAdherent() - $deja['montant']) : null,
        ];
    }

    /**
     * Le plafond est-il déjà atteint (plus rien ne peut être commandé) ?
     */
    public function isAtteint(User $user, JourDistrib $jour): bool
    {
        $reste = $this->reste($user, $jour);

        return (null !== $reste['poids'] && $reste['poids'] <= self::EPSILON)
            || (null !== $reste['montant'] && $reste['montant'] <= self::EPSILON);
    }

    /**
     * Message d'erreur si la nouvelle commande ferait dépasser un plafond, sinon null.
     */
    public function depassement(User $user, JourDistrib $jour, float $poids, float $montant): ?string
    {
        $reste = $this->reste($user, $jour);
        if (null !== $reste['poids'] && $poids > $reste['poids'] + self::EPSILON) {
            return sprintf(
                'Cette vente est limitée à %s kg par adhérent : vous pouvez encore commander %s kg, votre commande en fait %s.',
                self::nombre($jour->getMaxPoidsParAdherent()), self::nombre($reste['poids']), self::nombre($poids)
            );
        }
        if (null !== $reste['montant'] && $montant > $reste['montant'] + self::EPSILON) {
            return sprintf(
                'Cette vente est limitée à %s par adhérent : vous pouvez encore commander pour %s, votre commande fait %s.',
                self::euros($jour->getMaxMontantParAdherent()), self::euros($reste['montant']), self::euros($montant)
            );
        }

        return null;
    }

    private static function nombre(float $valeur): string
    {
        return rtrim(rtrim(number_format($valeur, 2, ',', ' '), '0'), ',');
    }

    private static function euros(float $valeur): string
    {
        return number_format($valeur, 2, ',', ' ') . ' €';
    }
}
