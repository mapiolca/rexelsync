# ChangeLog

## Non publié

- Détail et horodatage du stock Rexel sur les tarifs natifs, sans appel externe supplémentaire et sans modification du champ total existant.
- Infobulles selon les hooks Dolibarr disponibles et alertes de quantité non bloquantes sur les lignes fournisseurs, y compris sans JavaScript. Aucun envoi de commande à Rexel.
- Action administrative dédiée pour créer les champs facultatifs et enregistrer les nouveaux hooks, sans désactiver le module ni modifier les droits ou les travaux planifiés. Aucun détail historique inventé.

## 1.1.0 - 2026-12-01

- Synchronisation de la fiche client Rexel Découverte depuis les réglages : profil, adresses de livraison et dérogations dans un cache par entité. Les fiches imbriquées sont acceptées uniquement si elles correspondent au compte demandé.
- Diagnostic client par entité en cas d’échec, sans réponse brute, identifiant ni secret.
- Journal rattaché à l’entité de la ligne fournisseur, avec filtres de dates natifs, état facultatif et réinitialisation des filtres.
- Priorité du travail planifié et conservation du réglage de l’extrafield de stock lors de la désactivation. Identifiants de permissions 1.0.0 conservés, sans migration.
- Les nouvelles tables client sont créées à l’activation du module. La page Compatibilité distingue les fonctions intégrées, le périmètre Découverte restant et les fonctions Premium.

## 1.0.0 - 26/06/2026

- Version initiale du module
