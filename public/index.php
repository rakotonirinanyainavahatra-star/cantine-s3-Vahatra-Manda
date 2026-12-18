<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;
use App\Cantine;

Flight::set('flight.views.path', __DIR__ . '/../views');

// Page d'accueil : formulaire de réservation et liste des réservations.
Flight::route('GET /', function () {
    $pdo = Database::connexion();

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => null,        // texte affiché en haut de page
        'type' => 'succes',       // 'succes' ou 'erreur'
        'saisie' => [],           // valeurs à remettre dans le formulaire
        'dateJour' => '2026-03-02',
    ]);
});

// Renvoie à la vue les données nécessaires après une réservation.
Flight::route('POST /reserver', function () {
    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData();

    $client = (string) ($donnees['client'] ?? '');
    $menu = (string) ($donnees['menu'] ?? '');
    $couvertsTexte = (string) ($donnees['couverts'] ?? '');
    $dateDebut = (string) ($donnees['date_debut'] ?? '');
    $dateFin = (string) ($donnees['date_fin'] ?? '');
    $dateJour = (string) ($donnees['date_jour'] ?? '2026-03-02');

    $saisie = [
        'client' => $client,
        'menu' => $menu,
        'couverts' => $couvertsTexte,
        'date_debut' => $dateDebut,
        'date_fin' => $dateFin,
    ];

    // R1 : saisies correctes.
    $client = trim($client);
    $couvertsValides = preg_match('/\A[0-9]+\z/D', $couvertsTexte) === 1;
    $couverts = $couvertsValides ? (int) $couvertsTexte : 0;

    $stmtMenu = $pdo->prepare('SELECT code, prix FROM menus WHERE code = :code');
    $stmtMenu->execute([':code' => $menu]);
    $menuRow = $stmtMenu->fetch();
    $menuExiste = $menuRow !== false;

    if (mb_strlen($client) < 1
        || mb_strlen($client) > 40
        || !$couvertsValides
        || $couverts < 1
        || $couverts > 50
        || !$menuExiste
    ) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => 'R1 : une saisie est incorrecte.',
            'type' => 'erreur',
            'saisie' => $saisie,
            'dateJour' => $dateJour,
        ]);
        return;
    }

    // R2 : dates valides, fin après début, durée maximale de cinq jours.
    $debut = Cantine::dateValide($dateDebut);
    $fin = Cantine::dateValide($dateFin);
    if ($debut === null || $fin === null) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => 'R2 : les dates sont incorrectes.',
            'type' => 'erreur',
            'saisie' => $saisie,
            'dateJour' => $dateJour,
        ]);
        return;
    }

    $duree = Cantine::ecart($debut, $fin) + 1;
    if ($fin < $debut) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => 'R2 : la date de fin est avant la date de début.',
            'type' => 'erreur',
            'saisie' => $saisie,
            'dateJour' => $dateJour,
        ]);
        return;
    }
    if ($duree > 5) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => 'R2 : la durée est supérieure à 5 jours.',
            'type' => 'erreur',
            'saisie' => $saisie,
            'dateJour' => $dateJour,
        ]);
        return;
    }

    $jour = Cantine::dateValide($dateJour);
    if ($jour === null) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => 'R3 : la date du jour est invalide.',
            'type' => 'erreur',
            'saisie' => $saisie,
            'dateJour' => $dateJour,
        ]);
        return;
    }

    // R3 : le premier jour doit être au moins à deux jours.
    if (Cantine::ecart($jour, $debut) < 2) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => 'R3 : la réservation doit être faite au moins 2 jours avant le début.',
            'type' => 'erreur',
            'saisie' => $saisie,
            'dateJour' => $dateJour,
        ]);
        return;
    }

    // R4 : vérifier chaque jour sans dépasser 120 couverts.
    for ($i = 0; $i < $duree; $i++) {
        $jourReserve = $debut->modify("+$i day")->format('Y-m-d');
        if (Cantine::couvertsDejaReservés($pdo, $jourReserve) + $couverts > 120) {
            Flight::render('accueil', [
                'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
                'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
                'message' => 'R4 : la cuisine dépasse 120 couverts sur cette période.',
                'type' => 'erreur',
                'saisie' => $saisie,
                'dateJour' => $dateJour,
            ]);
            return;
        }
    }

    // R5, R6 et R7 : prix de base, majoration, remise et arrondi.
    $montant = Cantine::calculerMontant(
        $couverts,
        $duree,
        (int) $menuRow['prix'],
        $jour,
        $debut
    );

    $insert = $pdo->prepare(<<<'SQL'
        INSERT INTO reservations
            (client, menu, couverts, date_debut, date_fin, montant, statut,
             date_reservation, date_annulation, remboursement)
        VALUES
            (:client, :menu, :couverts, :date_debut, :date_fin, :montant, 'confirmee',
             :date_jour, NULL, 0)
        SQL);
    $insert->execute([
        ':client' => $client,
        ':menu' => $menu,
        ':couverts' => $couverts,
        ':date_debut' => $dateDebut,
        ':date_fin' => $dateFin,
        ':montant' => $montant,
        ':date_jour' => $dateJour,
    ]);

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => 'Réservation enregistrée — montant ' . number_format($montant, 0, '', ' ') . ' Ar.',
        'type' => 'succes',
        'saisie' => [],
        'dateJour' => $dateJour,
    ]);
});

// Annule une réservation et calcule son remboursement selon la règle R8.
Flight::route('POST /annuler/@id', function (string $id) {
    $pdo = Database::connexion();
    $donnees = Flight::request()->data->getData();
    $dateJourTexte = (string) ($donnees['date_jour'] ?? '2026-03-02');

    $stmtReservation = $pdo->prepare('SELECT * FROM reservations WHERE id = :id');
    $stmtReservation->execute([':id' => $id]);
    $reservation = $stmtReservation->fetch();

    $jour = Cantine::dateValide($dateJourTexte);

    if ($reservation === false
        || $jour === null
        || $reservation['statut'] === 'annulee'
    ) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => 'R8 : réservation inconnue, déjà annulée ou date du jour invalide.',
            'type' => 'erreur',
            'saisie' => [],
            'dateJour' => $dateJourTexte,
        ]);
        return;
    }

    $debut = Cantine::dateValide((string) $reservation['date_debut']);
    if ($debut === null) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => 'R8 : date de début de la réservation invalide.',
            'type' => 'erreur',
            'saisie' => [],
            'dateJour' => $dateJourTexte,
        ]);
        return;
    }

    $ecart = Cantine::ecart($jour, $debut);
    if ($ecart < 0) {
        Flight::render('accueil', [
            'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
            'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
            'message' => 'R8 : la réservation a déjà commencé.',
            'type' => 'erreur',
            'saisie' => [],
            'dateJour' => $dateJourTexte,
        ]);
        return;
    }

    $pourcentage = 0;
    if ($ecart >= 7) {
        $pourcentage = 100;
    } elseif ($ecart >= 3) {
        $pourcentage = 50;
    }

    $montant = (int) $reservation['montant'];
    $remboursement = intdiv($montant * $pourcentage, 100);

    $stmtAnnulation = $pdo->prepare(<<<'SQL'
        UPDATE reservations
        SET statut = 'annulee',
            date_annulation = :date_annulation,
            remboursement = :remboursement
        WHERE id = :id
        SQL);
    $stmtAnnulation->execute([
        ':date_annulation' => $dateJourTexte,
        ':remboursement' => $remboursement,
        ':id' => $id,
    ]);

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => 'Réservation annulée — remboursement ' . number_format($remboursement, 0, '', ' ') . ' Ar (' . $pourcentage . ' %).',
        'type' => 'succes',
        'saisie' => [],
        'dateJour' => $dateJourTexte,
    ]);
});

Flight::start();
