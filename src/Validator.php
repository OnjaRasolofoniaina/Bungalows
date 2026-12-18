<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;

final class Validator
{
    private array $erreurs = [];

    public function __construct(
        private PDO $db,
        private array $saisie,
        private string $jour
    ) {
        $this->valider();
    }

    public function erreurs(): array
    {
        return $this->erreurs;
    }

    private function valider(): void
    {
        $this->validerFormatDates();
        if ($this->erreurs !== []) return; // Stop si les dates sont invalides

        $this->validerLogiqueDates();
        $this->validerOccupation();
        $this->validerDisponibilite(); // R2
    }

    private function validerFormatDates(): void
    {
        $dates = [
            "La date d'arrivée" => $this->saisie['arrivee'] ?? '',
            'La date de départ' => $this->saisie['depart'] ?? '',
            'La date du jour' => $this->jour,
        ];
        foreach ($dates as $libelle => $date) {
            if (Dates::lire((string) $date) === null) {
                $this->erreurs[] = $libelle . ' est invalide.';
            }
        }
    }

    private function validerLogiqueDates(): void
    {
        $arrivee = (string) $this->saisie['arrivee'];
        $depart = (string) $this->saisie['depart'];

        if ($arrivee < $this->jour) {
            $this->erreurs[] = "La date d'arrivée ne peut pas être antérieure à la date du jour.";
        }
        if ($depart <= $arrivee) {
            $this->erreurs[] = 'La date de départ doit être strictement postérieure à la date d’arrivée.';
        } elseif (Dates::ecartJours($arrivee, $depart) > 30) {
            $this->erreurs[] = 'Le séjour ne peut pas dépasser 30 nuits.';
        }
    }

    private function validerOccupation(): void
    {
        $adultes = (int) ($this->saisie['adultes'] ?? 0);
        $enfants = (int) ($this->saisie['enfants'] ?? 0);

        if ($adultes < 1) {
            $this->erreurs[] = 'Le séjour doit comprendre au moins un adulte.';
        }

        $requete = $this->db->prepare('SELECT capacite FROM bungalow WHERE id = :id');
        $requete->execute([':id' => (int) ($this->saisie['id_bungalow'] ?? 0)]);
        $capacite = $requete->fetchColumn();

        if ($capacite === false) {
            $this->erreurs[] = 'Le bungalow sélectionné n’existe pas.';
        } else {
            $placesOccupees = $adultes + intdiv($enfants + 1, 2);
            if ($placesOccupees > (int) $capacite) {
                $this->erreurs[] = 'La capacité du bungalow est dépassée.';
            }
        }
    }

    private function validerDisponibilite(): void
    {
        $nuits = Dates::nuits($this->saisie['arrivee'], $this->saisie['depart']);
        $nuitsNoel = array_filter($nuits, fn($n) => substr($n, 5) >= '12-24' || substr($n, 5) <= '01-01') !== [];
        $hauteSaison = array_filter($nuits, fn($n) => Devis::coefficientSaison($n) === 150) !== [];
        $nuitsMinimum = $nuitsNoel ? 5 : ($hauteSaison ? 3 : 1);

        if (count($nuits) < $nuitsMinimum) {
            $this->erreurs[] = "Le séjour doit compter au moins {$nuitsMinimum} nuits.";
        }

        if (!Disponibilite::verifier(
            $this->db,
            (int) $this->saisie['id_bungalow'],
            $this->saisie['arrivee'],
            $this->saisie['depart']
        )) {
            $this->erreurs[] = 'Le bungalow est indisponible pour les dates choisies.';
        }
    }
}