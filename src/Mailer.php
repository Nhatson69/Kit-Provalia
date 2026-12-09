<?php
namespace Provalia;

// En production, ce service appelle le serveur SMTP de Provalia.
// Ici, les messages sont écrits dans un fichier pour pouvoir être testés.
class Mailer
{
    public static string $fichier = __DIR__ . '/../var/mails.log';

    public static function envoyer(string $destinataire, string $sujet, string $corps): void
    {
        $message = "A: $destinataire\nSujet: $sujet\n\n$corps\n----\n";
        file_put_contents(self::$fichier, $message, FILE_APPEND);
    }
}
