# Interfaces

Validé le 9 décembre 2026 (étude nogymv2, point 7). Design system : Archivo, thème clair pour
la gestion, thème nuit pour le site public, marque en 5 jetons (`brand`, `brand-strong`,
`brand-ink`, `brand-soft`, `hot`).

## Six principes

1. **Un écran = une tâche.** La caisse vend, l'accès scanne. Au plus 8 entrées de menu, chaque
   rôle ne voit que les siennes.
2. **Accueil par rôle.** Caissier : caisse ouverte, file du jour, scan. Gérant : journée du club,
   éléments à traiter, écarts. Propriétaire : soldes et chiffre par succursale, tendances.
3. **Trois tailles.** Téléphone (propriétaire, client : action principale en bas), tablette
   (accueil, borne : grandes cibles, scan plein écran), écran large (gestion : tableaux denses,
   filtres latéraux). Les composants s'adaptent par container queries.
4. **Réponse immédiate.** Recherche dès 2 caractères, actions sans rechargement, état
   « enregistré » visible, annulation 5 s sur les actions courantes, scan hors ligne.
5. **Chiffres lisibles.** Montants alignés à droite en chiffres tabulaires, une seule couleur
   d'alerte par écran, filtres enregistrables, export en un clic.
6. **Accessibilité et langues.** Contraste AA sur la couleur de marque, caisse entièrement au
   clavier, libellés qui tiennent en allemand, police de repli pour le chinois.

## Ordre des maquettes

1. Accueil du site public et tunnel d'achat (téléphone).
2. Centre de notifications et réglage d'une règle (téléphone et écran large).
3. Accueil gérant (tablette et écran large).
4. Caisse (tablette).
