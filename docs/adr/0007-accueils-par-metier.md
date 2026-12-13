# 0007 — Accueils par métier : registre de blocs, chiffres et choses à faire

Statut : acceptée (13 déc. 2026, module 0, PR 4).

## Contexte

La fiche de cadrage du module 0 (D8, validée le 13 déc. 2026) donne un accueil par métier :
le comptoir (rechercher, vendre, ce qui attend aujourd'hui), le gérant (la journée du club
comparée à l'habituel, à décider, à relancer, le point du jour pour WhatsApp), le propriétaire
(une carte par club, lisible sur téléphone). Le contenu de ces accueils vient de presque tous les
modules (ventes, clients, droits d'accès, site, notifications) et d'autres arriveront (accès,
caisse, trésorerie). La règle 1 du dépôt interdit à un module de lire les tables d'un autre.

## Décision

- **Un registre dans `App\Support\Home`**, rempli par chaque module au démarrage, comme le menu
  (`App\Support\Navigation`) :
  - `HomePanel` : un bloc Livewire, pour quels accueils (`HomeKind` : comptoir, gérant,
    propriétaire), dans quelle colonne, à quel rang, avec quelles permissions ;
  - `FigureSource` : des chiffres (`Figure` : clé, libellé, valeur entière, devise si c'est de
    l'argent, comparable ou non) pour une succursale et une période ;
  - `TodoSource` : des choses à faire aujourd'hui (`Todo` : libellé au pluriel, nombre, route,
    icône, permissions).
- **Le module Shell assemble** : `HomeKindResolver` choisit l'accueil (poste partagé → comptoir ;
  rôle d'organisation → propriétaire, ou gérant s'il regarde un club ; gérant → gérant ; sinon
  comptoir), `HomeFigures` additionne les succursales et calcule l'habituel, `HomeTodos` ne garde
  que ce que la personne peut traiter, `DayPoint` écrit le point du jour.
- **L'habituel** : pour un jour, la moyenne du même jour des 4 semaines passées jusqu'à la même
  heure, en ignorant les semaines sans aucune activité (installation neuve, jour de fermeture) ;
  pour une semaine ou un mois, la période précédente jusqu'au même moment. Les stocks (abonnés)
  ne se comparent pas : la source les marque `comparable: false` et ne les donne pas pour les
  périodes passées.
- **Tout est calculé à la lecture**, sans table de statistiques ni tâche planifiée (règle 7).
  Les blocs se rafraîchissent par `wire:poll` quand l'onglet est visible.
- **Changer de succursale** passe par l'action `SwitchBranch` (refuse une succursale non visible,
  ou la vue d'ensemble à qui n'a pas de rôle d'organisation), utilisée par le sélecteur du menu
  et par les boutons « Voir … » de l'accueil propriétaire. Interdit sur un poste partagé.
- Aucune dépendance ajoutée : le graphique par heure est en HTML et CSS, avec un tableau pour
  les lecteurs d'écran.

## Conséquences

- Un nouveau module ajoute son bloc ou son chiffre en quelques lignes dans son fournisseur de
  service, sans toucher au Shell ni aux autres modules.
- Les requêtes des chiffres sont faites par succursale et par période comparée (jusqu'à 5 par
  chiffre pour la journée) : acceptable au volume d'un club ; si un client a beaucoup de
  succursales, on ajoutera un cache court par succursale et par minute.
- Plus tard : « En salle » et les entrées par heure (module Accès), le fond de caisse (module
  Caisse), et l'indicatif du pays par défaut pour proposer WhatsApp sur les numéros locaux
  (module Clients).
