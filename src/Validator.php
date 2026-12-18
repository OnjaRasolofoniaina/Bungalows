<?php

declare(strict_types=1);

namespace Bungalows;

use Bungalows\Base;

class Validator
{
    private array $saisie;

    public function __construct(array $saisie)
    {
        $this->saisie = $saisie;
    }

    public function erreurs(): array
    {
        $erreurs = $this->validateDates(
            $this->saisie['arrivee'],
            $this->saisie['depart'],
            date('Y-m-d') // Simule la date du jour
        );

        $erreurs = array_merge($erreurs, $this->validerCapacite());
        $erreurs = array_merge($erreurs, $this->validerOccupation());

        // R5 & R7 : Valide la durée minimale en fonction de la saison
        $erreurs = array_merge($erreurs, $this->validerDureeMinimaleSaison());

        return $erreurs;
    }

    private function validerCapacite(): array
    {
        $db = Base::ouvrir();
        $stmt = $db->prepare('SELECT capacite FROM bungalow WHERE id = :id');
        $stmt->execute([':id' => $this->saisie['id_bungalow']]);
        $capacite = $stmt->fetchColumn();

        if ($capacite === false) {
            return ["Bungalow non trouvé."];
        }

        $occupation = $this->saisie['adultes'] + ceil($this->saisie['enfants'] / 2);

        if ($occupation > $capacite) {
            return ["La capacité du bungalow est dépassée."];
        }

        return [];
    }

    private function validerOccupation(): array
    {
        $erreurs = [];

        if ($this->saisie['adultes'] < 1) {
            $erreurs[] = "Il doit y avoir au moins un adulte.";
        }

        try {
            $arrivee = new \DateTime($this->saisie['arrivee']);
            $depart = new \DateTime($this->saisie['depart']);
            $duree = $depart->diff($arrivee)->days;

            if ($duree > 30) {
                $erreurs[] = "Le séjour ne peut pas dépasser 30 nuits.";
            }
        } catch (\Exception $e) {
            // Géré par validateDates
        }

        return $erreurs;
    }

    /**
     * R5: Vérifie la durée minimale du séjour en fonction de la saison.
     * @return array
     */
    private function validerDureeMinimaleSaison(): array
    {
        try {
            $arrivee = new \DateTime($this->saisie['arrivee']);
            $depart = new \DateTime($this->saisie['depart']);
            $duree = $depart->diff($arrivee)->days;

            $saisonInfo = $this->getSaisonInfo($arrivee);

            if ($duree < $saisonInfo['duree_minimale']) {
                return ["En saison {$saisonInfo['nom']}, le séjour doit être d'au moins {$saisonInfo['duree_minimale']} nuits."];
            }

        } catch (\Exception $e) {
            // Ne rien faire, la validité des dates est gérée par validateDates()
        }
        return [];
    }

    /**
     * Détermine si une date est en haute saison.
     * @param \DateTimeInterface $date
     * @return array ['haute_saison' => bool, 'nom' => string, 'duree_minimale' => int]
     */
    public static function getSaisonInfo(\DateTimeInterface $date): array
    {
        $annee = (int)$date->format('Y');
        $dateComparable = new \DateTime($annee . '-' . $date->format('m-d'));

        // Périodes de haute saison
        $hauteSaisonRanges = [
            [new \DateTime("$annee-07-01"), new \DateTime("$annee-08-31")],
            [new \DateTime("$annee-12-20"), new \DateTime("$annee-12-31")],
            [new \DateTime("$annee-01-01"), new \DateTime("$annee-01-05")]
        ];

        foreach ($hauteSaisonRanges as $range) {
            if ($dateComparable >= $range[0] && $dateComparable <= $range[1]) {
                return ['haute_saison' => true, 'nom' => 'haute', 'duree_minimale' => 7];
            }
        }

        return ['haute_saison' => false, 'nom' => 'basse', 'duree_minimale' => 2];
    }

    /**
     * @param string $date
     * @return bool
     */
    private function isDateValid(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        $year = (int)substr($date, 0, 4);
        $month = (int)substr($date, 5, 2);
        $day = (int)substr($date, 8, 2);
        return checkdate($month, $day, $year);
    }

    /**
     * Valide les dates d'arrivée et de départ.
     *
     * @param string $arrivee Date d'arrivée au format AAAA-MM-JJ.
     * @param string $depart Date de départ au format AAAA-MM-JJ.
     * @param string $dateJour Date du jour au format AAAA-MM-JJ.
     * @return array Tableau de messages d'erreur.
     */
    private function validateDates(string $arrivee, string $depart, string $dateJour): array
    {
        $errors = [];

        // R1: Validation du format des dates
        if (!$this->isDateValid($arrivee)) {
            $errors[] = "Le format de la date d'arrivée est invalide.";
        }
        if (!$this->isDateValid($depart)) {
            $errors[] = "Le format de la date de départ est invalide.";
        }
        if (!$this->isDateValid($dateJour)) {
            $errors[] = "Le format de la date du jour est invalide.";
        }

        // Si les formats sont invalides, on ne continue pas les autres vérifications
        if (!empty($errors)) {
            return $errors;
        }

        // R1: L'arrivée ne doit pas être dans le passé
        if ($arrivee < $dateJour) {
            $errors[] = "La date d'arrivée ne peut pas être antérieure à la date du jour.";
        }

        // R1: Le départ doit être strictement après l'arrivée
        if ($depart <= $arrivee) {
            $errors[] = "La date de départ doit être strictement postérieure à la date d'arrivée.";
        }

        return $errors;
    }
}