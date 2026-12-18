<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;

final class Validator
{
    public function __construct(
        private PDO $db,
        private array $saisie,
        private string $jour
    ) {
    }

    public function erreurs(): array
    {
        $dates = [
            "La date d'arrivée" => $this->saisie['arrivee'] ?? '',
            'La date de départ' => $this->saisie['depart'] ?? '',
            'La date du jour' => $this->jour,
        ];
        $erreursDates = [];

        foreach ($dates as $libelle => $date) {
            if (Dates::lire((string) $date) === null) {
                $erreursDates[] = $libelle . ' est invalide.';
            }
        }

        if ($erreursDates !== []) {
            return $erreursDates;
        }

        $arrivee = (string) $this->saisie['arrivee'];
        $depart = (string) $this->saisie['depart'];
        $adultes = (int) ($this->saisie['adultes'] ?? 0);
        $enfants = (int) ($this->saisie['enfants'] ?? 0);
        $erreurs = [];

        if ($arrivee < $this->jour) {
            $erreurs[] = "La date d'arrivée ne peut pas être antérieure à la date du jour.";
        }
        if ($depart <= $arrivee) {
            $erreurs[] = 'La date de départ doit être strictement postérieure à la date d’arrivée.';
        } elseif (Dates::ecartJours($arrivee, $depart) > 30) {
            $erreurs[] = 'Le séjour ne peut pas dépasser 30 nuits.';
        }

        if ($adultes < 1) {
            $erreurs[] = 'Le séjour doit comprendre au moins un adulte.';
        }
        if ($enfants < 0) {
            $erreurs[] = "Le nombre d'enfants ne peut pas être négatif.";
        }

        $requete = $this->db->prepare('SELECT capacite FROM bungalow WHERE id = :id');
        $requete->execute([':id' => (int) ($this->saisie['id_bungalow'] ?? 0)]);
        $capacite = $requete->fetchColumn();

        if ($capacite === false) {
            $erreurs[] = 'Le bungalow sélectionné n’existe pas.';
        } elseif ($adultes >= 0 && $enfants >= 0) {
            $placesOccupees = $adultes + intdiv($enfants + 1, 2);
            if ($placesOccupees > (int) $capacite) {
                $erreurs[] = 'La capacité du bungalow est dépassée.';
            }
        }

        return $erreurs;
    }
}
