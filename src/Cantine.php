<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use PDO;

final class Cantine
{
    public static function dateValide(string $texte): ?DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $texte)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $texte);
        $erreurs = DateTimeImmutable::getLastErrors();
        if ($date === false || ($erreurs !== false && ($erreurs['warning_count'] > 0 || $erreurs['error_count'] > 0))) {
            return null;
        }

        return $date->format('Y-m-d') === $texte ? $date : null;
    }

    public static function ecart(DateTimeImmutable $du, DateTimeImmutable $au): int
    {
        return (int) $du->diff($au)->format('%r%a');
    }

    public static function couvertsDejaReservés(PDO $pdo, string $jour): int
    {
        $stmt = $pdo->prepare(
            'SELECT COALESCE(SUM(couverts), 0)
             FROM reservations
             WHERE statut = \'confirmee\'
               AND date_debut <= :jour
               AND date_fin >= :jour'
        );
        $stmt->execute([':jour' => $jour]);

        return (int) $stmt->fetchColumn();
    }

    public static function calculerMontant(
        int $couverts,
        int $jours,
        int $prixCouvert,
        DateTimeImmutable $dateJour,
        DateTimeImmutable $dateDebut
    ): int {
        $repas = $couverts * $jours;
        $montant = $repas * $prixCouvert;

        $ecart = self::ecart($dateJour, $dateDebut);
        if ($ecart >= 2 && $ecart <= 4) {
            $montant += intdiv($montant * 10, 100);
        }

        if ($repas >= 100) {
            $montant -= intdiv($montant * 10, 100);
        }

        $reste = $montant % 100;
        if ($reste !== 0) {
            $montant += 100 - $reste;
        }

        return $montant;
    }
}
