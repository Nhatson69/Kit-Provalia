# Provalia — module Commandes

Provalia vend du matériel informatique, des livres techniques et des formations à des particuliers et à des entreprises.
Ce dépôt contient le **module Commandes** : création, validation, annulation et export mensuel des commandes.

## Pourquoi ce module doit être restructuré

L'équipe produit a deux demandes pour le prochain trimestre :

1. **Notifier les clients par SMS**, en plus du mail, quand une commande est validée.
2. **Exporter les ventes vers le nouvel ERP** de la comptabilité, en plus des formats CSV et JSON.

Aujourd'hui, toute la logique est concentrée dans `GestionCommande`, qui parle directement à la base de données, au serveur de mail et au système de fichiers.
Les dernières évolutions ont provoqué des régressions. Avant d'ajouter quoi que ce soit, l'équipe veut un module découpé en couches, dont l'architecture est vérifiée automatiquement.

## Règles métier

| Règle | Détail |
|---|---|
| TVA | `materiel` 20 %, `formation` 20 %, `livre` 5,5 %. Toute autre catégorie est refusée. |
| Remise volume | 3 % du montant HT si le montant HT de la commande est d'au moins 1 000 €. |
| Remise fidélité | 5 % du montant HT si le client a déjà acheté pour **plus de 5 000 € TTC** (commandes validées, hors commande en cours). |
| Cumul | Les deux remises s'additionnent (jusqu'à 8 %). |
| Calcul | TVA calculée ligne par ligne, après remise. Montants arrondis au centime. TTC = HT − remise + TVA. |
| Validation | Seule une commande en brouillon, avec au moins une ligne, peut être validée. Un mail récapitulatif est envoyé. |
| Annulation | Une commande déjà annulée ne peut pas l'être de nouveau. Le client est prévenu par mail si la commande était validée. |
| Export | Commandes validées d'un mois donné (`AAAA-MM`), au format `csv` ou `json`. |

## Structure actuelle

```
src/
  GestionCommande.php   point d'entrée appelé par le front-office
  Commande.php          entité + accès base + calcul de remise
  Client.php            entité + accès base + calcul de fidélité
  Database.php          connexion PDO statique (SQLite)
  Mailer.php            envoi de mail statique (écrit dans un fichier)
tests/
  CommandeTest.php      18 tests de caractérisation
  bootstrap.php         construction de l'environnement de test
  run.php               mini-lanceur de tests, sans dépendance
check-deps.php          vérification de l'architecture
autoload.php            Provalia\X\Y -> src/X/Y.php
docs/                   modèle d'ADR
```

## Commandes

```bash
php tests/run.php           # lance les tests : 18 tests, 0 échec attendu
php check-deps.php          # vérifie l'architecture
php check-deps.php --graphe # affiche aussi le graphe des dépendances
```

Seul PHP 8.1 ou plus récent est nécessaire, avec l'extension `pdo_sqlite`. Aucune installation par Composer.

## Contraintes à respecter

1. **Les méthodes publiques de `GestionCommande` ne changent pas** (nom, paramètres, retour) : le front-office les appelle. La classe peut devenir une simple façade.
2. **`tests/CommandeTest.php` ne doit pas être modifié.** Seul `tests/bootstrap.php` peut l'être, pour changer la façon dont `GestionCommande` est construite.
3. **Le schéma de la base de données ne change pas.**
4. **Les tests restent au vert à chaque commit.**

## Architecture cible imposée par l'équipe

Trois couches, sous les espaces de noms `Provalia\Domaine`, `Provalia\Application` et `Provalia\Infrastructure`.
Les règles sont écrites en tête de `check-deps.php` :

- le **Domaine** ne dépend de rien ;
- l'**Application** dépend seulement du Domaine ;
- l'**Infrastructure** dépend de l'Application et du Domaine ;
- ni le Domaine ni l'Application n'utilisent PDO, les fichiers ou le mail ;
- `Provalia\GestionCommande` peut rester hors couches : c'est le point d'entrée qui assemble l'application ;
- aucun cycle n'est autorisé.
