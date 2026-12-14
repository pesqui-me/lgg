# 0009 — Application installable (PWA) sans données en cache

Statut : acceptée (14 déc. 2026, module 0)

## Contexte

La fiche de cadrage du module 0 (D10) demande que l'équipe puisse installer NOGYM sur son
téléphone, sa tablette ou le poste d'accueil, comme une application : une icône sur l'écran
d'accueil, une fenêtre sans barre d'adresse, et un écran propre quand le réseau tombe.
L'espace client n'existe pas encore : son application viendra avec lui.

Les pages de gestion contiennent des données privées (clients, ventes, caisse). Un poste
d'accueil est partagé, et un téléphone peut être perdu.

## Décision

- **Manifeste** `/manifest.webmanifest`, généré par l'application : nom et couleurs de la
  marque réglés dans l'app (rien en dur), ouverture sur `/admin`, affichage `standalone`.
- **Icônes** `/app-icon/{192|512|maskable-512|180}.png`, dessinées à la volée en GD (déjà
  présent) et gardées 30 jours en cache serveur :
  - avec un logo téléversé : logo centré sur fond blanc ;
  - sans logo : le trait de la marque (−12°) sur la couleur de la marque.
  - L'URL porte une version (logo + couleur) : changer de logo change l'icône.
- **Service worker** `/sw.js`, servi par Laravel :
  - les pages passent **toujours par le réseau** ; si le réseau manque, la page
    « Pas de connexion » s'affiche, puis la page revient seule au retour du réseau ;
  - seuls les fichiers de `/build` (noms uniques à chaque version) sont gardés en cache ;
  - aucune réponse de page, d'API ou de Livewire n'est mise en cache ;
  - quand les fichiers de `/build` changent (nouvelle version), l'ancien cache est supprimé.
- **Bouton « Installer l'application »** en bas du menu : il n'apparaît que si le navigateur
  propose l'installation, ou sur iPhone/iPad avec l'aide « Partager puis Sur l'écran
  d'accueil ». Il disparaît une fois l'application installée.

Aucune nouvelle dépendance (pas de Workbox ni de paquet PWA) : le service worker tient en
une cinquantaine de lignes.

## Conséquences

- Pas de mode hors connexion pour les données : une vente ou un scan exige le réseau. Un
  mode hors ligne (file d'attente des ventes) demanderait une décision à part.
- Les notifications push sur téléphone pourront s'appuyer sur ce service worker plus tard.
- L'application du client (espace client) réutilisera le même mécanisme, avec son propre
  manifeste.
