<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;

final class Disponibilite
{
    
    public static function verifier(
        PDO $db,
        int $idBungalow,
        string $arrivee,
        string $depart,
        ?int $ignorerReservation = null
    ): bool {
        if (
            Dates::lire($arrivee) === null ||
            Dates::lire($depart) === null ||
            $depart <= $arrivee
        ) {
            return false;
        }

        // Recherche réservations et fermetures chevauchement
        $sql = "
            SELECT
                (
                    SELECT COUNT(*)FROM reservation
                    WHERE id_bungalow = :id_reservation
                    AND statut = 'CONFIRMEE'
                    AND arrivee < :depart
                    AND depart > :arrivee
                    AND (:ignorer IS NULL OR id != :ignorer)
                )
                +
                (
                    SELECT COUNT(*)
                    FROM fermeture
                    WHERE id_bungalow = :id_fermeture
                    AND debut < :depart
                    AND fin > :arrivee
                ) AS conflits
        ";

        $requete = $db->prepare($sql);

        $requete->execute([
            ':id_reservation' => $idBungalow,
            ':depart' => $depart,
            ':arrivee' => $arrivee,
            ':ignorer' => $ignorerReservation,
            ':id_fermeture' => $idBungalow,
        ]);

        $resultat = $requete->fetch();

        return (int) $resultat['conflits'] === 0;
    }
}