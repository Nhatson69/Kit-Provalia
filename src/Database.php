<?php
namespace Provalia;

use PDO;

class Database
{
    private static ?PDO $pdo = null;
    private static string $dsn = 'sqlite:' . __DIR__ . '/../var/provalia.sqlite';

    public static function configurer(string $dsn): void
    {
        self::$dsn = $dsn;
        self::$pdo = null;
    }

    public static function connexion(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = new PDO(self::$dsn);
            self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            self::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        }
        return self::$pdo;
    }

    public static function installerSchema(): void
    {
        $pdo = self::connexion();
        $pdo->exec('CREATE TABLE IF NOT EXISTS clients (
            id INTEGER PRIMARY KEY, nom TEXT NOT NULL, email TEXT NOT NULL, type TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS commandes (
            id INTEGER PRIMARY KEY AUTOINCREMENT, client_id INTEGER NOT NULL, statut TEXT NOT NULL,
            date_commande TEXT NOT NULL, total_ht REAL, remise REAL, total_tva REAL, total_ttc REAL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS lignes (
            id INTEGER PRIMARY KEY AUTOINCREMENT, commande_id INTEGER NOT NULL, designation TEXT NOT NULL,
            categorie TEXT NOT NULL, quantite INTEGER NOT NULL, prix_unitaire_ht REAL NOT NULL)');
    }
}
