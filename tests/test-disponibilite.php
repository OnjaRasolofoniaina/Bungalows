<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;
use Bungalows\Disponibilite;

// Création d'une base temporaire
$db = Base::enMemoire();

// Chargement des données de démonstration
$db->exec(file_get_contents(__DIR__ . '/../seed.sql'));

// Jeux d'essai
$tests = [
    [
        'nom' => 'Ylang occupé par Rasoa',
        'id' => 1,
        'arrivee' => '2027-01-14',
        'depart' => '2027-01-16',
        'attendu' => false,
    ],
    [
        'nom' => 'Ylang : une nuit en commun',
        'id' => 1,
        'arrivee' => '2027-01-13',
        'depart' => '2027-01-15',
        'attendu' => false,
    ],
    [
        'nom' => 'Ylang : arrivée le jour du départ',
        'id' => 1,
        'arrivee' => '2027-01-16',
        'depart' => '2027-01-18',
        'attendu' => true,
    ],
    [
        'nom' => 'Vanille fermé pour travaux',
        'id' => 2,
        'arrivee' => '2027-03-02',
        'depart' => '2027-03-04',
        'attendu' => false,
    ],
    [
        'nom' => 'Vanille : départ le jour de fermeture',
        'id' => 2,
        'arrivee' => '2027-02-27',
        'depart' => '2027-03-01',
        'attendu' => true,
    ],
    [
        'nom' => 'Vanille : arrivée le jour de réouverture',
        'id' => 2,
        'arrivee' => '2027-03-08',
        'depart' => '2027-03-10',
        'attendu' => true,
    ],
    [
        'nom' => 'Ylang : période libre en décembre',
        'id' => 1,
        'arrivee' => '2026-12-10',
        'depart' => '2026-12-12',
        'attendu' => true,
    ],
    [
        'nom' => 'Ylang : période libre en février',
        'id' => 1,
        'arrivee' => '2027-02-10',
        'depart' => '2027-02-13',
        'attendu' => true,
    ],
];

// Exécution des tests
$reussis = 0;
$echoues = 0;

echo "\n====================================\n";
echo "   TESTS DE DISPONIBILITE - R2\n";
echo "====================================\n\n";

foreach ($tests as $test) {
    $resultat = Disponibilite::verifier(
        $db,
        $test['id'],
        $test['arrivee'],
        $test['depart']
    );

    $correct = $resultat === $test['attendu'];

    if ($correct) {
        echo "[REUSSI] ";
        $reussis++;
    } else {
        echo "[ECHEC]  ";
        $echoues++;
    }

    echo $test['nom'] . "\n";

    echo "         Attendu : "
        . ($test['attendu'] ? 'Disponible' : 'Indisponible') . "\n";

    echo "         Obtenu  : "
        . ($resultat ? 'Disponible' : 'Indisponible') . "\n\n";
}

echo "====================================\n";
echo "RESULTAT FINAL\n";
echo "Réussis : $reussis\n";
echo "Échoués : $echoues\n";
echo "====================================\n";
