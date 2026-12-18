# NOTES du binôme

## Le binôme

|            | Nom et prénom                  | Numéro d'étudiant | Identifiant GitHub ou GitLab   |
| ---------- | ------------------------------ | ----------------- | ------------------------------ |
| Étudiant A | RANDRIANARIVELO Manda Narovana | ETU004713         | mandaarivelo3-design           |
| Étudiant B | RAKOTONIRINA Vahatra Ny Aina   | ETU004833         | rakotonirinanyainavahatra-star |

Adresse du dépôt public : 
https://github.com/rakotonirinanyainavahatra-star/cantine-s3-Vahatra-Manda.git
---

## Aide-mémoire

### Flight : lire un formulaire et réafficher la page

```php
Flight::route('POST /reserver', function () {
    $donnees = Flight::request()->data->getData();   // tableau : nom du champ => valeur
    $client = $donnees['client'] ?? '';              // '' si le champ est absent

    // ... contrôles, enregistrement ...

    Flight::render('accueil', [
        // mêmes clés que dans la route GET / : reservations, menus, message, type, saisie, dateJour
    ]);
});

Flight::route('POST /annuler/@id', function (string $id) {
    // $id vient de l'adresse : /annuler/6 donne '6'
});
```

### PDO : requête préparée

```php
$pdo = Database::connexion();

$stmt = $pdo->prepare('SELECT prix FROM menus WHERE code = :code');
$stmt->execute([':code' => $menu]);
$prix = $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = :id');
$stmt->execute([':id' => $id]);
$ligne = $stmt->fetch();
```

- `INSERT` et `UPDATE` : même principe, avec `execute([...])`. `$pdo->lastInsertId()` donne le numéro créé.
- `SUM(colonne)` additionne, `COALESCE(SUM(colonne), 0)` donne 0 quand il n'y a aucune ligne.
- Les dates `AAAA-MM-JJ` se comparent comme du texte : `'2026-03-10' <= '2026-03-12'` est vrai, en PHP comme en SQL.

### Dates en PHP

```php
// Écart en jours entre deux dates (négatif si la seconde est avant la première)
$a = new DateTime('2026-03-02');
$b = new DateTime('2026-03-10');
$ecart = (int) $a->diff($b)->format('%r%a');      // 8

// Vérifier qu'une date existe vraiment
$d = DateTime::createFromFormat('!Y-m-d', $texte);
$valide = $d !== false && $d->format('Y-m-d') === $texte;   // 2026-02-30 : faux

// Passer au jour suivant
$jour = new DateTime('2026-03-10');
$jour->modify('+1 day');                           // 2026-03-11
```

### Argent : entiers seulement

```php
$dixPourCent = intdiv($montant * 10, 100);   // division entière : pas de virgule
```

Pour l'arrondi à la centaine supérieure, les résultats à obtenir sont : 4 950 → 5 000, 5 000 → 5 000, 5 001 → 5 100.
Cherchez une méthode avec `intdiv` ou avec `%` (le reste de la division), puis vérifiez-la sur ces trois valeurs.

---

## Nos décisions

R1 et R2 sont vérifiées dans l’ordre avant R3 et R4 dans la route POST /reserver.
R3 calcule l’écart entre la date du jour et le premier jour de la période.
R4 parcourt chaque jour de la période et additionne les couverts des réservations confirmées.

---

## Réponses aux questions de réflexion

### Niveau 1

1. Les contrôles du navigateur améliorent l’expérience, mais ils peuvent être contournés ou désactivés. Le PHP reste nécessaire pour contrôler réellement les données reçues sur le serveur.
2. La règle est appliquée dans le calcul R4 avec le filtre `statut = 'confirmee'`. Une réservation annulée est ignorée, sinon Mme Hanta pourrait recevoir des refus injustifiés parce que des places déjà libérées seraient comptées.
3. L’ordre fixe garantit un seul message prévisible. Par exemple, un nom absent avec une date fin avant début et un début trop proche déclenchera R1 en premier.

### Niveau 2

1. 
2. 
3. 
