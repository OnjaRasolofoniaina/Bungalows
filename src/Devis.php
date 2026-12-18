<?php
declare(strict_types=1);

namespace Bungalows;

use PDO;
use RuntimeException;

final class Devis
{
    public function __construct(
        private PDO $db,
        private array $saisie,
        private string $jour
    ) {
    }

    public function calculer(): array
    {
        $requete = $this->db->prepare('SELECT prix_base FROM bungalow WHERE id = :id');
        $requete->execute([':id' => (int) $this->saisie['id_bungalow']]);
        $prixBase = $requete->fetchColumn();

        if ($prixBase === false) {
            throw new RuntimeException('Le bungalow sélectionné n’existe pas.');
        }

        $nuits = array_map(
            fn (string $date): array => $this->tariferNuit($date, (int) $prixBase),
            Dates::nuits($this->saisie['arrivee'], $this->saisie['depart'])
        );

        $nombreNuits = count($nuits);
        $nuitsNoel = array_filter(
            $nuits,
            static function (array $nuit): bool {
                $moisJour = substr($nuit['date'], 5);
                return $moisJour >= '12-24' || $moisJour <= '01-01';
            }
        ) !== [];
        $hauteSaison = array_filter(
            $nuits,
            static fn (array $nuit): bool => $nuit['haute_saison']
        ) !== [];
        $nuitsMinimum = $nuitsNoel ? 5 : ($hauteSaison ? 3 : 1);
        $erreurs = [];

        if ($nombreNuits < $nuitsMinimum) {
            $erreurs[] = "Le séjour doit compter au moins {$nuitsMinimum} nuits.";
        }
        if (!Disponibilite::verifier(
            $this->db,
            (int) $this->saisie['id_bungalow'],
            $this->saisie['arrivee'],
            $this->saisie['depart']
        )) {
            $erreurs[] = 'Le bungalow est indisponible pour les dates choisies.';
        }

        if ($erreurs !== []) {
            return ['erreurs' => $erreurs];
        }

        $calcul = CalculTarif::calculer(
            $this->db,
            $nuits,
            $this->saisie['email'],
            $this->jour,
            $this->saisie['arrivee'],
            (int) $this->saisie['adultes']
        );

        $ligneRemise = $calcul['pourcentage_remise'] > 0
            ? [
                'Remise — ' . $calcul['type_remise'] . ' (' . $calcul['pourcentage_remise'] . ' %)',
                $calcul['remise'],
            ]
            : ['Remise', 'Aucune'];

        return [
            'lignes' => [
                ['Nombre de nuits', (string) $calcul['nuits']],
                ['Sous-total', $calcul['sous_total']],
                $ligneRemise,
                ['Net', $calcul['net']],
                ['Taxe de séjour (à régler sur place)', $calcul['taxe']],
                ['Total', $calcul['total']],
                ['Acompte à verser', $calcul['acompte']],
            ],
            'detail' => array_map(
                static fn (array $nuit): array => [$nuit['date'], $nuit['prix']],
                $nuits
            ),
        ];
    }

    private function tariferNuit(string $date, int $prixBase): array
    {
        $coefficientSaison = self::coefficientSaison($date);
        $dateNuit = Dates::lire($date);
        if ($dateNuit === null) {
            throw new RuntimeException('La date d’une nuit du séjour est invalide.');
        }
        $coefficientWeekEnd = in_array((int) $dateNuit->format('N'), [5, 6], true) ? 120 : 100;
        $prix = intdiv(
            $prixBase * $coefficientSaison * $coefficientWeekEnd + 5000,
            10000
        );

        return [
            'date' => $date,
            'prix' => $prix,
            'haute_saison' => $coefficientSaison === 150,
        ];
    }

    private static function coefficientSaison(string $date): int
    {
        $moisJour = substr($date, 5);

        if (
            ($moisJour >= '07-15' && $moisJour <= '09-15')
            || $moisJour >= '12-15'
            || $moisJour <= '01-05'
        ) {
            return 150;
        }

        if (
            ($moisJour >= '05-01' && $moisJour <= '07-14')
            || ($moisJour >= '09-16' && $moisJour <= '11-30')
        ) {
            return 120;
        }

        return 100;
    }
}
class Devis
{
    private \PDO $db;
    private array $saisie;
    private array $bungalow;

    public function __construct(\PDO $db, array $saisie)
    {
        $this->db = $db;
        $this->saisie = $saisie;

        $stmt = $this->db->prepare('SELECT * FROM bungalow WHERE id = :id');
        $stmt->execute([':id' => $this->saisie['id_bungalow']]);
        $this->bungalow = $stmt->fetch();
    }

    public function calculer(): array
    {
        $detail = [];
        $total = 0;
        $dateCourante = new \DateTime($this->saisie['arrivee']);
        $dateDepart = new \DateTime($this->saisie['depart']);

        while ($dateCourante < $dateDepart) {
            $prixNuit = (float)$this->bungalow['prix_base'];
            $saisonInfo = Validator::getSaisonInfo($dateCourante);

            // R6: Majoration Haute Saison
            if ($saisonInfo['haute_saison']) {
                $prixNuit *= 1.5; // +50%
            }

            // R6: Majoration Week-end (vendredi ou samedi)
            $jourSemaine = (int)$dateCourante->format('N'); // 5 pour Vendredi, 6 pour Samedi
            if ($jourSemaine === 5 || $jourSemaine === 6) {
                $prixNuit *= 1.25; // +25%
            }

            $detail[] = [
                'date' => $dateCourante->format('Y-m-d'),
                'prix' => round($prixNuit),
                'haute_saison' => $saisonInfo['haute_saison']
            ];

            $total += round($prixNuit);
            $dateCourante->modify('+1 day');
        }

        // R7: Format de sortie
        return [
            'lignes' => [
                ['Séjour pour ' . $this->saisie['adultes'] . ' adulte(s) et ' . $this->saisie['enfants'] . ' enfant(s)', '' ],
                ['Prix total du séjour', (int)$total],
            ],
            'detail' => array_map(fn($d) => [$d['date'], $d['prix']], $detail),
            'reservable' => true
        ];
    }
}
