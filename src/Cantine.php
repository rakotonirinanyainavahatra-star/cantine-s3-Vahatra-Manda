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

    public static function montant(
        int $couverts,
        int $jours,
        int $prixDuCouvert,
        DateTimeImmutable $dateJour,
        DateTimeImmutable $dateDebut
    ): int {
        $base = $couverts * $jours * $prixDuCouvert;
        $ecart = self::ecart($dateJour, $dateDebut);

        $apresMajoration = $base;
        if ($ecart >= 2 && $ecart <= 4) {
            $apresMajoration += intdiv($base * 10, 100);
        }

        $repas = $couverts * $jours;
        $apresRemise = $apresMajoration;
        if ($repas >= 100) {
            $apresRemise -= intdiv($apresMajoration * 10, 100);
        }

        $reste = $apresRemise % 100;
        return $reste === 0 ? $apresRemise : $apresRemise + (100 - $reste);
    }
}
