<?php
namespace Provalia;

class Commande
{
    public array $lignes = [];

    public function __construct(
        public int $id,
        public Client $client,
        public string $statut,
        public string $date
    ) {
    }

    public static function charger(int $id): Commande
    {
        $pdo = Database::connexion();
        $st = $pdo->prepare('SELECT * FROM commandes WHERE id = ?');
        $st->execute([$id]);
        $c = $st->fetch();
        if (!$c) {
            throw new \RuntimeException("Commande $id introuvable");
        }
        $commande = new Commande((int) $c['id'], Client::charger((int) $c['client_id']), $c['statut'], $c['date_commande']);
        $st = $pdo->prepare('SELECT * FROM lignes WHERE commande_id = ? ORDER BY id');
        $st->execute([$id]);
        $commande->lignes = $st->fetchAll();
        return $commande;
    }

    public static function totalValidePourClient(int $clientId, int $sauf = 0): float
    {
        $st = Database::connexion()->prepare(
            "SELECT COALESCE(SUM(total_ttc), 0) FROM commandes WHERE client_id = ? AND statut = 'validee' AND id <> ?"
        );
        $st->execute([$clientId, $sauf]);
        return (float) $st->fetchColumn();
    }

    public function montantHt(): float
    {
        $ht = 0;
        foreach ($this->lignes as $l) {
            $ht += $l['quantite'] * $l['prix_unitaire_ht'];
        }
        return $ht;
    }

    public function tauxRemise(): float
    {
        $taux = $this->client->tauxFidelite($this->id);
        if ($this->montantHt() >= 1000) {
            $taux += 0.03;
        }
        return $taux;
    }
}
