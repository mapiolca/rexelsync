# ChangeLog

## Non publié

- Correction des filtres du journal : le statut vide ne restreint plus les résultats et le bouton Vider réinitialise tous les filtres.
- Conservation d’un diagnostic client par entité après une synchronisation en erreur, sans réponse brute, identifiant ni secret dans le diagnostic.
- Lecture des fiches clients imbriquées en vérifiant le numéro de compte demandé ; les réponses vides, ambiguës ou en erreur ne remplacent pas le cache.

- Ajout de la synchronisation de la fiche client Rexel Découverte, avec cache par entité pour profil, adresses de livraison et dérogations.
- Ajout de l’onglet interne Clients Rexel dans la configuration du module.
- Mise à jour de la page Compatibilité pour distinguer les fonctionnalités Découverte couvertes, les unités, devis et commandes non intégrés et les endpoints Premium indisponibles.
- Corrections socle : priorité cron, conservation des réglages à la désactivation, logs rattachés à l’entité de la ligne fournisseur, datepicker natif sur les logs et colspan des listes.

## 1.0.0 - 26/06/2026

- Version initiale du module
