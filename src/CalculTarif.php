<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;
use DateTimeImmutable;

final class CalculTarif
{
    public static function calculer(
        PDO $db,
        array $nuits,
        string $email,
        string $jour,
        string $arrivee,
        int $adultes
    ): array {
        $nombreNuits = count($nuits);

        // 1. Sous-total et détection de la haute saison
        $sousTotal = 0;
        $hauteSaison = false;

        foreach ($nuits as $nuit) {
            $sousTotal += (int) $nuit['prix'];

            if ($nuit['haute_saison']) {
                $hauteSaison = true;
            }
        }

        // 2. Remise de longue durée
        $remiseLongueDuree = 0;

        if ($nombreNuits >= 14) {
            $remiseLongueDuree = 15;
        } elseif ($nombreNuits >= 7) {
            $remiseLongueDuree = 10;
        }

        // 3. Nombre de séjours terminés du client
        $sql = "
            SELECT COUNT(*)
            FROM reservation
            WHERE LOWER(TRIM(email)) = LOWER(TRIM(:email))
              AND statut = 'CONFIRMEE'
              AND depart <= :jour
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':email' => $email,
            ':jour' => $jour
        ]);

        $sejoursTermines = (int) $stmt->fetchColumn();

        // 4. Remise de fidélité (sauf si haute saison)
        $remiseFidelite = 0;

        if (!$hauteSaison) {
            if ($sejoursTermines >= 5) {
                $remiseFidelite = 8;
            } elseif ($sejoursTermines >= 2) {
                $remiseFidelite = 5;
            }
        }

        // 5. Choix d'une seule remise
        // En cas d'égalité, priorité à la longue durée.
        if ($remiseLongueDuree >= $remiseFidelite) {
            $pourcentageRemise = $remiseLongueDuree;
            $typeRemise = $pourcentageRemise > 0
                ? 'Longue durée'
                : 'Aucune';
        } else {
            $pourcentageRemise = $remiseFidelite;
            $typeRemise = 'Fidélité';
        }

        $montantRemise = intdiv(
            $sousTotal * $pourcentageRemise + 50,
            100
        );

        // 6. Net après remise
        $net = $sousTotal - $montantRemise;

        // 7. Taxe : 2 000 Ar par adulte, sur 7 nuits maximum
        $nuitsTaxees = min($nombreNuits, 7);
        $taxe = 2000 * $adultes * $nuitsTaxees;

        // 8. Total
        $total = $net + $taxe;

        // 9. Acompte
        $dateJour = new DateTimeImmutable($jour);
        $dateArrivee = new DateTimeImmutable($arrivee);
        $joursAvant = (int) $dateJour->diff($dateArrivee)->format('%a');

        if ($joursAvant < 7) {
            $acompte = $net;
        } else {
            // 30 % arrondi au millier supérieur
            $acompte = intdiv(
                $net * 30 + 99999,
                100000
            ) * 1000;

            $acompte = min($acompte, $net);
        }

        return [
            'nuits' => $nombreNuits,
            'sous_total' => $sousTotal,
            'type_remise' => $typeRemise,
            'pourcentage_remise' => $pourcentageRemise,
            'remise' => $montantRemise,
            'net' => $net,
            'taxe' => $taxe,
            'total' => $total,
            'acompte' => $acompte,
            'detail' => $nuits
        ];
    }
}