<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;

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

    $client = trim((string) ($donnees['client'] ?? ''));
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
    $longueurClient = mb_strlen($client);
    $couvertsValides = preg_match('/\A[0-9]+\z/D', $couvertsTexte) === 1;
    $couverts = $couvertsValides ? (int) $couvertsTexte : 0;

    $stmtMenu = $pdo->prepare('SELECT code FROM menus WHERE code = :code');
    $stmtMenu->execute([':code' => $menu]);
    $menuExiste = $stmtMenu->fetchColumn() !== false;

    if ($longueurClient < 1 || $longueurClient > 40
        || !$couvertsValides || $couverts < 1 || $couverts > 50
        || !$menuExiste) {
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

    // R2 : dates correctes et durée au plus égale à cinq jours.
    $parserDate = static function (string $texte): ?DateTimeImmutable {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $texte);
        if ($date === false || $date->format('Y-m-d') !== $texte) {
            return null;
        }
        return $date;
    };

    $debut = $parserDate($dateDebut);
    $fin = $parserDate($dateFin);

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

    $ecartJours = (int) $debut->diff($fin)->format('%a');
    $duree = $ecartJours + 1;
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

    $insert = $pdo->prepare(<<<'SQL'
        INSERT INTO reservations
            (client, menu, couverts, date_debut, date_fin, montant, statut,
             date_reservation, date_annulation, remboursement)
        VALUES
            (:client, :menu, :couverts, :date_debut, :date_fin, 0, 'confirmee',
             :date_jour, NULL, 0)
        SQL);
    $insert->execute([
        ':client' => $client,
        ':menu' => $menu,
        ':couverts' => $couverts,
        ':date_debut' => $dateDebut,
        ':date_fin' => $dateFin,
        ':date_jour' => $dateJour,
    ]);

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => 'Réservation enregistrée.',
        'type' => 'succes',
        'saisie' => [],
        'dateJour' => $dateJour,
    ]);
});

Flight::start();
