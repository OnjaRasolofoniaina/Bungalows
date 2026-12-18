<?php
declare(strict_types=1);

// Lancer : php -S localhost:8000 -t public   (depuis le dossier du projet)
require __DIR__ . '/../vendor/autoload.php';

use Bungalows\Base;
use Bungalows\Validator;
use Bungalows\Devis;
use Bungalows\Devis;

Flight::set('flight.views.path', __DIR__ . '/../app/views');

/**
 * Affiche la page. Variables transmises à la vue (toutes facultatives) :
 *   saisie    : tableau des champs du formulaire, pour les réafficher
 *   resultat  : ['erreurs' => [textes], 'lignes' => [[libellé, valeur], ...],
 *                'detail' => [[nuit, prix], ...], 'reservable' => true|false]
 *   message   : ['type' => 'ok' | 'erreur', 'texte' => '...']
 */
function page(array $extra = []): void
{
    $db = Base::ouvrir();
    Flight::render('accueil', $extra + [
        'bungalows' => $db->query('SELECT * FROM bungalow ORDER BY id')->fetchAll(),
        'reservations' => $db->query('SELECT r.*, b.nom AS bungalow FROM reservation r JOIN bungalow b ON b.id = r.id_bungalow ORDER BY r.arrivee, r.id')->fetchAll(),
        'jour' => jourDuFormulaire(),
        'saisie' => [],
        'resultat' => null,
        'message' => null,
    ]);
}

/** Lit les champs du formulaire de demande de séjour. */
function demande(): array
{
    $d = Flight::request()->data;
    return [
        'id_bungalow' => (int) $d->id_bungalow,
        'nom_client' => trim((string) $d->nom_client),
        'email' => trim((string) $d->email),
        'arrivee' => (string) $d->arrivee,
        'depart' => (string) $d->depart,
        'adultes' => (int) $d->adultes,
        'enfants' => (int) $d->enfants,
        'jour' => (string) $d->jour,
    ];
}

/** Date du jour du formulaire (simulation). Par défaut : la vraie date du jour. */
function jourDuFormulaire(): string
{
    $jour = (string) (Flight::request()->data->jour ?: Flight::request()->query->jour);
    return $jour !== '' ? $jour : date('Y-m-d');
}

Flight::route('GET /', fn () => page());

// À AJOUTER PAR VOUS (voir tp-etudiant.md) :
//   POST /devis          calcule et affiche le devis, ou les refus
Flight::route('POST /devis', function (): void {
    $db = Base::ouvrir();
    $saisie = demande();
    $jour = jourDuFormulaire();
    $validator = new Validator($db, $saisie, $jour);
    $erreurs = $validator->erreurs();

    if ($erreurs !== []) {
        $resultat = ['erreurs' => $erreurs];
    } else {
        $devis = new Devis($db, $saisie, $jour);
        $resultat = $devis->calculer();
        // Calcul du devis à implémenter
        $resultat = [];
    }

    page(['saisie' => $saisie, 'jour' => $jour, 'resultat' => $resultat]);
});
//   POST /reserver       enregistre la réservation
//   POST /annuler/@id    annule une réservation
Flight::route('POST /annuler/@id', function ($id) {
    $db = Base::ouvrir();
    $jour = jourDuFormulaire();
    $message = [];

    $stmt = $db->prepare("SELECT * FROM reservation WHERE id = ?");
    $stmt->execute([$id]);
    $reservation = $stmt->fetch();

    // R13: Contrôle du statut et de la date
    if (!$reservation) {
        $message = ['type' => 'erreur', 'texte' => "La réservation #$id n'existe pas."];
    } elseif ($reservation['statut'] !== 'CONFIRMEE') {
        $message = ['type' => 'erreur', 'texte' => "La réservation #$id a déjà été annulée ou est dans un état ne permettant pas l'annulation."];
    } elseif ($jour >= $reservation['arrivee']) {
        $message = ['type' => 'erreur', 'texte' => "Impossible d'annuler un séjour qui est déjà commencé ou passé."];
    } else {
        // R14: Calcul du remboursement
        $dateAnnulation = new DateTime($jour);
        $dateArrivee = new DateTime($reservation['arrivee']);
        $delai = $dateAnnulation->diff($dateArrivee)->days;
        $verse = $reservation['verse'];
        $remboursement = 0;

        if ($delai > 30) {
            $remboursement = $verse; // 100%
        } elseif ($delai >= 15) {
            $remboursement = $verse * 0.5; // 50%
        }
        // Moins de 15 jours, remboursement reste à 0

        $penalite = $verse - $remboursement;

        // Persistance en base de données
        $updateStmt = $db->prepare(
            "UPDATE reservation SET statut = 'ANNULEE', penalite = ?, remboursement = ? WHERE id = ?"
        );
        $updateStmt->execute([$penalite, $remboursement, $id]);

        $message = ['type' => 'ok', 'texte' => "La réservation #$id a bien été annulée. Remboursement : $remboursement Ar, Pénalité : $penalite Ar."];
    }

    page(['message' => $message]);
});


Flight::start();
