<?php
// Prépare un environnement de test neuf : base SQLite en mémoire et fichier de mails vide.
// C'est le SEUL fichier de tests que vous avez le droit de modifier pendant la restructuration
// (pour changer la façon dont GestionCommande est construite).

use Provalia\Database;
use Provalia\GestionCommande;
use Provalia\Mailer;

/**
 * @return array{0: GestionCommande, 1: PDO, 2: string} la façade, la connexion et le fichier de mails
 */
function environnement(): array
{
    $fichierMails = sys_get_temp_dir() . '/provalia-mails-' . uniqid() . '.log';
    file_put_contents($fichierMails, '');

    Database::configurer('sqlite::memory:');
    Database::installerSchema();
    Mailer::$fichier = $fichierMails;

    return [new GestionCommande(), Database::connexion(), $fichierMails];
}
