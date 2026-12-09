<?php
namespace Provalia;

class Client
{
    public function __construct(
        public int $id,
        public string $nom,
        public string $email,
        public string $type
    ) {
    }

    public static function charger(int $id): Client
    {
        $st = Database::connexion()->prepare('SELECT * FROM clients WHERE id = ?');
        $st->execute([$id]);
        $c = $st->fetch();
        if (!$c) {
            throw new \RuntimeException("Client $id introuvable");
        }
        return new Client((int) $c['id'], $c['nom'], $c['email'], $c['type']);
    }

    // Fidélité : 5 % si le client a déjà acheté pour plus de 5000 € TTC
    // (commandes validées, sans compter la commande en cours)
    public function tauxFidelite(int $saufCommande = 0): float
    {
        $total = Commande::totalValidePourClient($this->id, $saufCommande);
        if ($total > 5000) {
            return 0.05;
        }
        return 0.0;
    }
}
