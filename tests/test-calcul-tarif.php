<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;
use Bungalows\CalculTarif;

$db = Base::enMemoire();
$db->exec(file_get_contents(__DIR__ . '/../seed.sql'));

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
    [
        ['date' => '2027-02-08', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-09', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-10', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-11', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-12', 'prix' => 216000, 'haute_saison' => false],
        ['date' => '2027-02-13', 'prix' => 216000, 'haute_saison' => false],
        ['date' => '2027-02-14', 'prix' => 180000, 'haute_saison' => false],
    ],
    'inconnu@exemple.mg',
    '2026-12-18',
    '2027-02-08',
    2
);

verifier('Test B - longue durée', [
    'sous_total' => 1332000,
    'remise' => 133200,
    'net' => 1198800,
    'taxe' => 28000,
    'acompte' => 360000
], $resultat);

// TEST D : fidélité 8 % (Faly : 5 séjours terminés)
$resultat = CalculTarif::calculer(
    $db,
    [
        ['date' => '2027-02-08', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-09', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-10', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-11', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-12', 'prix' => 216000, 'haute_saison' => false],
    ],
    'faly@exemple.mg',
    '2026-12-18',
    '2027-02-08',
    3
);

verifier('Test D - fidélité 8 %', [
    'sous_total' => 936000,
    'remise' => 74880,
    'net' => 861120,
    'taxe' => 30000,
    'acompte' => 259000
], $resultat);

// TEST E : aucune fidélité en haute saison
$resultat = CalculTarif::calculer(
    $db,
    [
        ['date' => '2027-07-15', 'prix' => 324000, 'haute_saison' => true],
        ['date' => '2027-07-16', 'prix' => 324000, 'haute_saison' => true],
        ['date' => '2027-07-17', 'prix' => 324000, 'haute_saison' => true],
        ['date' => '2027-07-18', 'prix' => 216000, 'haute_saison' => true],
        ['date' => '2027-07-19', 'prix' => 162000, 'haute_saison' => true],
    ],
    'faly@exemple.mg',
    '2026-12-18',
    '2027-07-15',
    2
);

verifier('Test E - fidélité interdite en haute saison', [
    'remise' => 0,
    'net' => 1350000,
    'taxe' => 20000,
    'acompte' => 405000
], $resultat);

// TEST G : acompte égal au net si arrivée dans moins de 7 jours
$resultat = CalculTarif::calculer(
    $db,
    fabriquerNuits(10, 260000),
    'inconnu@exemple.mg',
    '2027-02-26',
    '2027-03-01',
    2
);

verifier('Test G - acompte intégral', [
    'remise' => 260000,
    'net' => 2340000,
    'taxe' => 28000,
    'acompte' => 2340000
], $resultat);

// TEST C : longue durée prioritaire sur fidélité
$resultat = CalculTarif::calculer(
    $db,
    [
        ['date' => '2027-02-08', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-09', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-10', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-11', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-12', 'prix' => 216000, 'haute_saison' => false],
        ['date' => '2027-02-13', 'prix' => 216000, 'haute_saison' => false],
        ['date' => '2027-02-14', 'prix' => 180000, 'haute_saison' => false],
    ],
    'faly@exemple.mg',
    '2026-12-18',
    '2027-02-08',
    2
);

verifier('Test C - longue durée contre fidélité', [
    'sous_total' => 1332000,
    'pourcentage_remise' => 10,
    'remise' => 133200,
    'net' => 1198800,
    'taxe' => 28000,
    'acompte' => 360000
], $resultat);

// TEST D2 : fidélité 5 %
$resultat = CalculTarif::calculer(
    $db,
    [
        ['date' => '2027-02-08', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-09', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-10', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-11', 'prix' => 180000, 'haute_saison' => false],
        ['date' => '2027-02-12', 'prix' => 216000, 'haute_saison' => false],
    ],
    'rakoto@exemple.mg',
    '2026-12-18',
    '2027-02-08',
    2
);

verifier('Test D2 - fidélité 5 %', [
    'sous_total' => 936000,
    'pourcentage_remise' => 5,
    'remise' => 46800,
    'net' => 889200,
    'taxe' => 20000,
    'acompte' => 267000
], $resultat);

// TEST F : remise de 15 % et taxe plafonnée à 7 nuits
$nuitsF = [];

for ($i = 1; $i <= 14; $i++) {
    $date = sprintf('2027-03-%02d', $i);
    $weekend = in_array($i, [5, 6, 12, 13], true);

    $nuitsF[] = [
        'date' => $date,
        'prix' => $weekend ? 300000 : 250000,
        'haute_saison' => false
    ];
}

$resultat = CalculTarif::calculer(
    $db,
    $nuitsF,
    'inconnu@exemple.mg',
    '2026-12-18',
    '2027-03-01',
    2
);

verifier('Test F - 14 nuits', [
    'sous_total' => 3700000,
    'pourcentage_remise' => 15,
    'remise' => 555000,
    'net' => 3145000,
    'taxe' => 28000,
    'acompte' => 944000
], $resultat);

// TEST H : séjour traversant le Nouvel An
$resultat = CalculTarif::calculer(
    $db,
    [
        ['date' => '2027-12-28', 'prix' => 270000, 'haute_saison' => true],
        ['date' => '2027-12-29', 'prix' => 270000, 'haute_saison' => true],
        ['date' => '2027-12-30', 'prix' => 270000, 'haute_saison' => true],
        ['date' => '2027-12-31', 'prix' => 324000, 'haute_saison' => true],
        ['date' => '2028-01-01', 'prix' => 324000, 'haute_saison' => true],
        ['date' => '2028-01-02', 'prix' => 270000, 'haute_saison' => true],
    ],
    'inconnu@exemple.mg',
    '2026-12-18',
    '2027-12-28',
    2
);

verifier('Test H - Nouvel An', [
    'sous_total' => 1728000,
    'remise' => 0,
    'net' => 1728000,
    'taxe' => 24000,
    'acompte' => 519000
], $resultat);

echo "\nFin des tests.\n";