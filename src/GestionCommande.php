<?php
namespace Provalia;

// Point d'entrée du module Commandes, appelé par le front-office.
// ATTENTION : la signature des méthodes publiques ne doit pas changer.
class GestionCommande
{
    public function creerCommande(int $clientId, array $lignes, string $date): int
    {
        $pdo = Database::connexion();
        Client::charger($clientId); // vérifie que le client existe
        $pdo->prepare("INSERT INTO commandes (client_id, statut, date_commande) VALUES (?, 'brouillon', ?)")
            ->execute([$clientId, $date]);
        $id = (int) $pdo->lastInsertId();
        foreach ($lignes as $l) {
            $pdo->prepare('INSERT INTO lignes (commande_id, designation, categorie, quantite, prix_unitaire_ht) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, $l['designation'], $l['categorie'], $l['quantite'], $l['prix_unitaire_ht']]);
        }
        return $id;
    }

    public function valider(int $id): array
    {
        $commande = Commande::charger($id);
        if ($commande->statut !== 'brouillon') {
            throw new \DomainException("La commande $id n'est pas un brouillon");
        }
        if (count($commande->lignes) === 0) {
            throw new \DomainException("La commande $id ne contient aucune ligne");
        }

        $ht = $commande->montantHt();
        $taux = $commande->tauxRemise();
        $remise = $ht * $taux;

        // TVA par catégorie, calculée après remise
        $tva = 0;
        foreach ($commande->lignes as $l) {
            switch ($l['categorie']) {
                case 'livre':
                    $t = 0.055;
                    break;
                case 'materiel':
                case 'formation':
                    $t = 0.20;
                    break;
                default:
                    throw new \DomainException('Catégorie inconnue : ' . $l['categorie']);
            }
            $tva += $l['quantite'] * $l['prix_unitaire_ht'] * $t * (1 - $taux);
        }

        $ht = round($ht, 2);
        $remise = round($remise, 2);
        $tva = round($tva, 2);
        $ttc = round($ht - $remise + $tva, 2);

        Database::connexion()
            ->prepare("UPDATE commandes SET statut = 'validee', total_ht = ?, remise = ?, total_tva = ?, total_ttc = ? WHERE id = ?")
            ->execute([$ht, $remise, $tva, $ttc, $id]);

        $corps = "Bonjour " . $commande->client->nom . ",\n\n"
            . "Votre commande n°$id est validée.\n"
            . "Total HT : " . number_format($ht, 2, ',', ' ') . " €\n"
            . "Remise : " . number_format($remise, 2, ',', ' ') . " €\n"
            . "TVA : " . number_format($tva, 2, ',', ' ') . " €\n"
            . "Total TTC : " . number_format($ttc, 2, ',', ' ') . " €\n";
        Mailer::envoyer($commande->client->email, "Commande n°$id validée", $corps);

        return ['ht' => $ht, 'remise' => $remise, 'tva' => $tva, 'ttc' => $ttc];
    }

    public function annuler(int $id): void
    {
        $commande = Commande::charger($id);
        if ($commande->statut === 'annulee') {
            throw new \DomainException("La commande $id est déjà annulée");
        }
        Database::connexion()->prepare("UPDATE commandes SET statut = 'annulee' WHERE id = ?")->execute([$id]);
        if ($commande->statut === 'validee') {
            Mailer::envoyer($commande->client->email, "Commande n°$id annulée", "Votre commande n°$id a été annulée.\n");
        }
    }

    // $mois au format AAAA-MM ; $format : 'csv' ou 'json'
    public function exporterMensuel(string $mois, string $fichier, string $format = 'csv'): int
    {
        $st = Database::connexion()->prepare(
            "SELECT c.id, cl.nom, c.date_commande, c.total_ht, c.remise, c.total_tva, c.total_ttc
             FROM commandes c JOIN clients cl ON cl.id = c.client_id
             WHERE c.statut = 'validee' AND substr(c.date_commande, 1, 7) = ? ORDER BY c.id"
        );
        $st->execute([$mois]);
        $lignes = $st->fetchAll();

        if ($format === 'csv') {
            $contenu = "id;client;date;total_ht;remise;tva;total_ttc\n";
            foreach ($lignes as $l) {
                $contenu .= $l['id'] . ';' . $l['nom'] . ';' . $l['date_commande'] . ';'
                    . number_format($l['total_ht'], 2, '.', '') . ';'
                    . number_format($l['remise'], 2, '.', '') . ';'
                    . number_format($l['total_tva'], 2, '.', '') . ';'
                    . number_format($l['total_ttc'], 2, '.', '') . "\n";
            }
        } elseif ($format === 'json') {
            $data = [];
            foreach ($lignes as $l) {
                $data[] = [
                    'id' => (int) $l['id'], 'client' => $l['nom'], 'date' => $l['date_commande'],
                    'total_ht' => (float) $l['total_ht'], 'remise' => (float) $l['remise'],
                    'tva' => (float) $l['total_tva'], 'total_ttc' => (float) $l['total_ttc'],
                ];
            }
            $contenu = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        } else {
            throw new \InvalidArgumentException("Format inconnu : $format");
        }

        file_put_contents($fichier, $contenu);
        return count($lignes);
    }
}
