<?php
// Tests de caractérisation du module Commandes.
// Ils décrivent le comportement ACTUEL : ils doivent rester au vert à chaque commit.
// Ne les modifiez pas.

function client(PDO $pdo, int $id, string $nom = 'Dupont', string $type = 'particulier'): void
{
    $pdo->prepare('INSERT INTO clients (id, nom, email, type) VALUES (?, ?, ?, ?)')
        ->execute([$id, $nom, strtolower($nom) . '@exemple.fr', $type]);
}

function ligne(string $designation, string $categorie, int $quantite, float $prix): array
{
    return ['designation' => $designation, 'categorie' => $categorie, 'quantite' => $quantite, 'prix_unitaire_ht' => $prix];
}

function test_creer_une_commande_la_met_en_brouillon(): void
{
    [$gestion, $pdo] = environnement();
    client($pdo, 1);
    $id = $gestion->creerCommande(1, [ligne('Clavier', 'materiel', 2, 100)], '2026-11-05');
    egal('brouillon', $pdo->query("SELECT statut FROM commandes WHERE id = $id")->fetchColumn());
    egal(1, (int) $pdo->query("SELECT COUNT(*) FROM lignes WHERE commande_id = $id")->fetchColumn());
}

function test_creer_une_commande_pour_un_client_inconnu_echoue(): void
{
    [$gestion] = environnement();
    leve(RuntimeException::class, fn() => $gestion->creerCommande(99, [ligne('Clavier', 'materiel', 1, 10)], '2026-11-05'));
}

function test_valider_une_commande_simple(): void
{
    [$gestion, $pdo] = environnement();
    client($pdo, 1);
    $id = $gestion->creerCommande(1, [ligne('Clavier', 'materiel', 2, 100)], '2026-11-05');
    egal(['ht' => 200.0, 'remise' => 0.0, 'tva' => 40.0, 'ttc' => 240.0], $gestion->valider($id));
    egal('validee', $pdo->query("SELECT statut FROM commandes WHERE id = $id")->fetchColumn());
}

function test_les_livres_ont_une_tva_reduite(): void
{
    [$gestion, $pdo] = environnement();
    client($pdo, 1);
    $id = $gestion->creerCommande(1, [ligne('Clean Code', 'livre', 1, 40), ligne('Souris', 'materiel', 1, 60)], '2026-11-05');
    egal(['ht' => 100.0, 'remise' => 0.0, 'tva' => 14.2, 'ttc' => 114.2], $gestion->valider($id));
}

function test_remise_volume_a_partir_de_1000_euros_ht(): void
{
    [$gestion, $pdo] = environnement();
    client($pdo, 1);
    $id = $gestion->creerCommande(1, [ligne('Formation PHP', 'formation', 1, 1000)], '2026-11-05');
    egal(['ht' => 1000.0, 'remise' => 30.0, 'tva' => 194.0, 'ttc' => 1164.0], $gestion->valider($id));
}

function test_pas_de_remise_volume_juste_en_dessous_du_seuil(): void
{
    [$gestion, $pdo] = environnement();
    client($pdo, 1);
    $id = $gestion->creerCommande(1, [ligne('Écran', 'materiel', 1, 999.99)], '2026-11-05');
    egal(0.0, $gestion->valider($id)['remise']);
}

function test_remise_fidelite_au_dela_de_5000_euros_ttc_deja_achetes(): void
{
    [$gestion, $pdo] = environnement();
    client($pdo, 1);
    $ancienne = $gestion->creerCommande(1, [ligne('Serveur', 'materiel', 1, 5000)], '2026-10-01');
    $gestion->valider($ancienne); // 5000 HT - 3 % + TVA = 5820 TTC
    $id = $gestion->creerCommande(1, [ligne('Clavier', 'materiel', 1, 100)], '2026-11-05');
    egal(['ht' => 100.0, 'remise' => 5.0, 'tva' => 19.0, 'ttc' => 114.0], $gestion->valider($id));
}

function test_remises_fidelite_et_volume_cumulees(): void
{
    [$gestion, $pdo] = environnement();
    client($pdo, 1);
    $ancienne = $gestion->creerCommande(1, [ligne('Serveur', 'materiel', 1, 5000)], '2026-10-01');
    $gestion->valider($ancienne);
    $id = $gestion->creerCommande(1, [ligne('Livres équipe', 'livre', 10, 50), ligne('Écrans', 'materiel', 2, 300)], '2026-11-05');
    egal(['ht' => 1100.0, 'remise' => 88.0, 'tva' => 135.7, 'ttc' => 1147.7], $gestion->valider($id));
}

function test_une_commande_annulee_ne_compte_pas_pour_la_fidelite(): void
{
    [$gestion, $pdo] = environnement();
    client($pdo, 1);
    $ancienne = $gestion->creerCommande(1, [ligne('Serveur', 'materiel', 1, 5000)], '2026-10-01');
    $gestion->valider($ancienne);
    $gestion->annuler($ancienne);
    $id = $gestion->creerCommande(1, [ligne('Clavier', 'materiel', 1, 100)], '2026-11-05');
    egal(0.0, $gestion->valider($id)['remise']);
}

function test_valider_deux_fois_est_refuse(): void
{
    [$gestion, $pdo] = environnement();
    client($pdo, 1);
    $id = $gestion->creerCommande(1, [ligne('Clavier', 'materiel', 1, 100)], '2026-11-05');
    $gestion->valider($id);
    leve(DomainException::class, fn() => $gestion->valider($id));
}

function test_valider_une_commande_vide_est_refuse(): void
{
    [$gestion, $pdo] = environnement();
    client($pdo, 1);
    $id = $gestion->creerCommande(1, [], '2026-11-05');
    leve(DomainException::class, fn() => $gestion->valider($id));
}

function test_une_categorie_inconnue_est_refusee(): void
{
    [$gestion, $pdo] = environnement();
    client($pdo, 1);
    $id = $gestion->creerCommande(1, [ligne('Abonnement', 'service', 1, 10)], '2026-11-05');
    leve(DomainException::class, fn() => $gestion->valider($id));
}

function test_la_validation_envoie_un_mail_recapitulatif(): void
{
    [$gestion, $pdo, $mails] = environnement();
    client($pdo, 1, 'Martin');
    $id = $gestion->creerCommande(1, [ligne('Formation PHP', 'formation', 1, 1000)], '2026-11-05');
    $gestion->valider($id);
    $contenu = file_get_contents($mails);
    vrai(str_contains($contenu, 'A: martin@exemple.fr'), 'destinataire absent');
    vrai(str_contains($contenu, "Sujet: Commande n°$id validée"), 'sujet absent');
    vrai(str_contains($contenu, 'Bonjour Martin,'), 'salutation absente');
    vrai(str_contains($contenu, 'Total TTC : 1 164,00 €'), 'total TTC absent');
}

function test_annuler_une_commande_validee_previent_le_client(): void
{
    [$gestion, $pdo, $mails] = environnement();
    client($pdo, 1);
    $id = $gestion->creerCommande(1, [ligne('Clavier', 'materiel', 1, 100)], '2026-11-05');
    $gestion->valider($id);
    $gestion->annuler($id);
    egal('annulee', $pdo->query("SELECT statut FROM commandes WHERE id = $id")->fetchColumn());
    vrai(str_contains(file_get_contents($mails), "Sujet: Commande n°$id annulée"), 'mail d\'annulation absent');
}

function test_annuler_un_brouillon_n_envoie_pas_de_mail(): void
{
    [$gestion, $pdo, $mails] = environnement();
    client($pdo, 1);
    $id = $gestion->creerCommande(1, [ligne('Clavier', 'materiel', 1, 100)], '2026-11-05');
    $gestion->annuler($id);
    egal('', file_get_contents($mails));
    leve(DomainException::class, fn() => $gestion->annuler($id));
}

function test_export_csv_des_commandes_validees_du_mois(): void
{
    [$gestion, $pdo] = environnement();
    client($pdo, 1, 'Dupont');
    client($pdo, 2, 'Martin');
    $a = $gestion->creerCommande(1, [ligne('Clavier', 'materiel', 2, 100)], '2026-11-05');
    $b = $gestion->creerCommande(2, [ligne('Formation PHP', 'formation', 1, 1000)], '2026-11-20');
    $gestion->creerCommande(1, [ligne('Souris', 'materiel', 1, 20)], '2026-11-21'); // brouillon : exclu
    $c = $gestion->creerCommande(2, [ligne('Livre', 'livre', 1, 30)], '2026-12-01'); // autre mois : exclu
    $gestion->valider($a);
    $gestion->valider($b);
    $gestion->valider($c);

    $fichier = sys_get_temp_dir() . '/export-' . uniqid() . '.csv';
    egal(2, $gestion->exporterMensuel('2026-11', $fichier));
    egal(
        "id;client;date;total_ht;remise;tva;total_ttc\n"
        . "$a;Dupont;2026-11-05;200.00;0.00;40.00;240.00\n"
        . "$b;Martin;2026-11-20;1000.00;30.00;194.00;1164.00\n",
        file_get_contents($fichier)
    );
}

function test_export_json(): void
{
    [$gestion, $pdo] = environnement();
    client($pdo, 1, 'Dupont');
    $a = $gestion->creerCommande(1, [ligne('Clavier', 'materiel', 2, 100)], '2026-11-05');
    $gestion->valider($a);
    $fichier = sys_get_temp_dir() . '/export-' . uniqid() . '.json';
    egal(1, $gestion->exporterMensuel('2026-11', $fichier, 'json'));
    egal(
        [['id' => $a, 'client' => 'Dupont', 'date' => '2026-11-05', 'total_ht' => 200, 'remise' => 0, 'tva' => 40, 'total_ttc' => 240]],
        json_decode(file_get_contents($fichier), true)
    );
}

function test_export_dans_un_format_inconnu_est_refuse(): void
{
    [$gestion] = environnement();
    leve(InvalidArgumentException::class, fn() => $gestion->exporterMensuel('2026-11', '/tmp/x', 'xml'));
}
