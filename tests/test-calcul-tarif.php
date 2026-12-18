<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;
use Bungalows\CalculTarif;

$db = Base::ouvrir();

function verifier(string $nom, array $attendu, array $obtenu): void
{
    $ok = true;

    foreach ($attendu as $cle => $valeur) {
        if ($obtenu[$cle] !== $valeur) {
            $ok = false;
            echo "  ERREUR $cle : attendu $valeur, obtenu {$obtenu[$cle]}\n";
        }
    }

    echo ($ok ? "[OK] " : "[ECHEC] ") . $nom . "\n";
}

function fabriquerNuits(int $nombre, int $prix, bool $haute = false): array
{
    $nuits = [];

    for ($i = 0; $i < $nombre; $i++) {
        $nuits[] = [
            'date' => '2027-02-08',
            'prix' => $prix,
            'haute_saison' => $haute
        ];
    }

    return $nuits;
}

// TEST A : 3 nuits, aucune remise
$resultat = CalculTarif::calculer(
    $db,
    [
        ['date' => '2027-02-04', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-05', 'prix' => 216000, 'haute_saison' => false],
        ['date' => '2027-02-06', 'prix' => 216000, 'haute_saison' => false],
    ],
    'inconnu@exemple.mg',
    '2026-12-18',
    '2027-02-04',
    2
);

verifier('Test A - aucune remise', [
    'sous_total' => 612000,
    'remise' => 0,
    'net' => 612000,
    'taxe' => 12000,
    'acompte' => 184000
], $resultat);

// TEST B : 7 nuits, remise longue durée
$resultat = CalculTarif::calculer(
    $db,
    fabriquerNuits(7, 190285), // Total : 1 332 000
    'inconnu@exemple.mg',
    '2026-12-18',
    '2027-02-08',
    2
);

verifier('Test B - longue durée', [
    'sous_total' => 1331995,
    'remise' => 133200,
    'net' => 1198795,
    'taxe' => 28000,
    'acompte' => 360000
], $resultat);

echo "\nFin des tests.\n";