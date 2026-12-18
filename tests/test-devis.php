<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;
use Bungalows\Devis;
use Bungalows\Validator;

$db = Base::enMemoire();
$db->exec(file_get_contents(__DIR__ . '/../seed.sql'));

function verifier(bool $condition, string $cas): void
{
    if (!$condition) {
        throw new RuntimeException("Échec du test : {$cas}");
    }

    echo "[OK] {$cas}\n";
}

function demande(array $overrides = []): array
{
    return $overrides + [
        'id_bungalow' => 2,
        'nom_client' => 'Client test',
        'email' => 'inconnu@exemple.mg',
        'arrivee' => '2027-02-04',
        'depart' => '2027-02-07',
        'adultes' => 2,
        'enfants' => 0,
    ];
}

function resultat(PDO $db, array $saisie, string $jour = '2026-12-18'): array
{
    $erreurs = (new Validator($db, $saisie, $jour))->erreurs();

    return $erreurs !== []
        ? ['erreurs' => $erreurs]
        : (new Devis($db, $saisie, $jour))->calculer();
}

function valeur(array $resultat, string $libelle): int|string
{
    foreach ($resultat['lignes'] ?? [] as [$nom, $valeur]) {
        if ($nom === $libelle) {
            return $valeur;
        }
    }

    throw new RuntimeException("Ligne de devis absente : {$libelle}");
}

$invalidDate = resultat($db, demande([
    'arrivee' => '2027-02-30',
    'adultes' => 0,
    'enfants' => 4,
]));
verifier(
    count($invalidDate['erreurs']) === 1
        && str_contains($invalidDate['erreurs'][0], "date d'arrivée"),
    'Une date invalide masque les autres refus'
);

$capacity = resultat($db, demande([
    'id_bungalow' => 1,
    'adultes' => 2,
    'enfants' => 1,
]));
verifier(
    count($capacity['erreurs']) === 1
        && str_contains($capacity['erreurs'][0], 'capacité'),
    'La capacité compte deux enfants comme une place'
);

$capacityBoundary = (new Validator(
    $db,
    demande(['adultes' => 2, 'enfants' => 4]),
    '2026-12-18'
))->erreurs();
verifier($capacityBoundary === [], 'Deux adultes et quatre enfants tiennent dans quatre places');

$noAdult = resultat($db, demande(['adultes' => 0]));
verifier(
    count($noAdult['erreurs']) === 1
        && str_contains($noAdult['erreurs'][0], 'adulte'),
    'Au moins un adulte est obligatoire'
);

$thirtyNights = (new Validator(
    $db,
    demande(['arrivee' => '2027-02-01', 'depart' => '2027-03-03']),
    '2026-12-18'
))->erreurs();
$thirtyOneNights = (new Validator(
    $db,
    demande(['arrivee' => '2027-02-01', 'depart' => '2027-03-04']),
    '2026-12-18'
))->erreurs();
verifier($thirtyNights === [], 'Un séjour de 30 nuits est accepté par la validation');
verifier(
    count($thirtyOneNights) === 1 && str_contains($thirtyOneNights[0], '30 nuits'),
    'Un séjour de plus de 30 nuits est refusé'
);

$pastArrival = (new Validator(
    $db,
    demande(['arrivee' => '2026-12-17', 'depart' => '2026-12-20']),
    '2026-12-18'
))->erreurs();
verifier(
    count($pastArrival) === 1 && str_contains($pastArrival[0], 'antérieure'),
    'Une arrivée dans le passé est refusée'
);

$quote = resultat($db, demande());
verifier(
    $quote['detail'] === [
        ['2027-02-04', 180000],
        ['2027-02-05', 216000],
        ['2027-02-06', 216000],
    ],
    'Le tarif applique la majoration du vendredi et du samedi'
);
verifier(valeur($quote, 'Sous-total') === 612000, 'Le sous-total du devis A est exact');
verifier(valeur($quote, 'Acompte à verser') === 184000, 'L’acompte est arrondi au millier supérieur');

$longStay = resultat($db, demande([
    'arrivee' => '2027-02-08',
    'depart' => '2027-02-15',
]));
verifier(valeur($longStay, 'Sous-total') === 1332000, 'Le devis B calcule le prix des sept nuits');
verifier(valeur($longStay, 'Remise — Longue durée (10 %)') === 133200, 'La remise longue durée est de 10 %');
verifier(valeur($longStay, 'Net') === 1198800, 'Le net du devis B est exact');
verifier(valeur($longStay, 'Taxe de séjour (à régler sur place)') === 28000, 'La taxe est plafonnée aux sept premières nuits');

$mediumSeason = resultat($db, demande([
    'arrivee' => '2027-05-01',
    'depart' => '2027-05-04',
]));
verifier(
    $mediumSeason['detail'][0] === ['2027-05-01', 259200],
    'La saison moyenne se multiplie avec la majoration du samedi'
);

$loyalty = resultat($db, demande([
    'arrivee' => '2027-02-08',
    'depart' => '2027-02-13',
    'email' => '  FALY@EXEMPLE.MG ',
    'adultes' => 3,
    'enfants' => 1,
]));
verifier(valeur($loyalty, 'Remise — Fidélité (8 %)') === 74880, 'La fidélité ignore la casse et les espaces du courriel');
verifier(valeur($loyalty, 'Taxe de séjour (à régler sur place)') === 30000, 'La taxe dépend du nombre d’adultes');

$rakotoLoyalty = resultat($db, demande([
    'arrivee' => '2027-02-08',
    'depart' => '2027-02-13',
    'email' => 'rakoto@exemple.mg',
]));
verifier(
    valeur($rakotoLoyalty, 'Remise — Fidélité (5 %)') === 46800,
    'Deux séjours terminés donnent une remise fidélité de 5 %'
);

$highSeason = resultat($db, demande([
    'arrivee' => '2027-07-13',
    'depart' => '2027-07-18',
    'email' => 'faly@exemple.mg',
]));
verifier(valeur($highSeason, 'Remise') === 'Aucune', 'La fidélité est désactivée si une nuit est en haute saison');
verifier($highSeason['detail'][2] === ['2027-07-15', 270000], 'Le coefficient haute saison s’applique à chaque nuit');
verifier($highSeason['detail'][3] === ['2027-07-16', 324000], 'Saison et week-end se multiplient');

$holidayMinimum = resultat($db, demande([
    'arrivee' => '2027-12-24',
    'depart' => '2027-12-27',
]));
verifier(
    count($holidayMinimum['erreurs']) === 1
        && str_contains($holidayMinimum['erreurs'][0], '5 nuits'),
    'Le séjour de Noël exige cinq nuits'
);

$highSeasonMinimum = resultat($db, demande([
    'arrivee' => '2027-07-14',
    'depart' => '2027-07-16',
]));
verifier(
    count($highSeasonMinimum['erreurs']) === 1
        && str_contains($highSeasonMinimum['erreurs'][0], '3 nuits'),
    'Une nuit de haute saison impose trois nuits minimum'
);

$unavailable = resultat($db, demande([
    'id_bungalow' => 1,
    'arrivee' => '2027-01-14',
    'depart' => '2027-01-16',
]));
verifier(
    count($unavailable['erreurs']) === 1
        && str_contains($unavailable['erreurs'][0], 'indisponible'),
    'Une réservation confirmée bloque le devis'
);

$fourteenNights = resultat($db, demande([
    'id_bungalow' => 3,
    'arrivee' => '2027-03-01',
    'depart' => '2027-03-15',
]));
verifier(valeur($fourteenNights, 'Sous-total') === 3700000, 'Le tarif du séjour de 14 nuits est exact');
verifier(
    valeur($fourteenNights, 'Remise — Longue durée (15 %)') === 555000,
    'Quatorze nuits donnent une remise longue durée de 15 %'
);
verifier(valeur($fourteenNights, 'Acompte à verser') === 944000, 'L’acompte de 30 % est arrondi au millier supérieur');

$newYear = resultat($db, demande([
    'arrivee' => '2027-12-28',
    'depart' => '2028-01-03',
]));
verifier(valeur($newYear, 'Sous-total') === 1728000, 'Les saisons restent correctes au passage du Nouvel An');

$exactlySevenDays = resultat(
    $db,
    demande(['arrivee' => '2027-02-04', 'depart' => '2027-02-07']),
    '2027-01-28'
);
$sixDays = resultat(
    $db,
    demande(['arrivee' => '2027-02-04', 'depart' => '2027-02-07']),
    '2027-01-29'
);
verifier(valeur($exactlySevenDays, 'Acompte à verser') === 184000, 'À sept jours, l’acompte reste à 30 %');
verifier(valeur($sixDays, 'Acompte à verser') === 612000, 'À moins de sept jours, le net entier est exigé');

echo "Tests du devis terminés.\n";
