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
            throw new RuntimeException('Le bungalow sélectionné n’existe pas. Devrait être attrapé par le Validator.');
        }

        $nuits = array_map(
            fn (string $date): array => $this->tariferNuit($date, (int) $prixBase),
            Dates::nuits($this->saisie['arrivee'], $this->saisie['depart'])
        );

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
            'reservable' => true, // Ajout de la clé reservable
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

    public static function coefficientSaison(string $date): int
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