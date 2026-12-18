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
