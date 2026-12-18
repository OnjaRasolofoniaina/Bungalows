<?php

declare(strict_types=1);

namespace Bungalows;

class Validator
{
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
    public function validateDates(string $arrivee, string $depart, string $dateJour): array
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