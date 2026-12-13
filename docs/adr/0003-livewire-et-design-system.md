# 0003 — Livewire 4 et design system des écrans de gestion

Statut : acceptée (9 déc. 2026)

## Contexte

La phase 1 ouvre les premiers écrans (connexion, cloche, réglages). `docs/ARCHITECTURE.md` §8
prévoit Blade + Livewire + Alpine pour la gestion et l'espace client ; `docs/UX.md` demande des
actions sans rechargement et une recherche dès 2 caractères.

## Décision

- `livewire/livewire` ^4.4 (production). Alpine est fourni par Livewire : pas de paquet npm en plus.
- Composants **en classes** dans chaque module (`app/Modules/<Module>/Livewire`), vues dans le
  module (`<module>::livewire.*`), enregistrés par le ServiceProvider du module. Ils restent
  minces (règle 3) : valider, appeler une Action, répondre.
- Design system : les jetons du design system NOGYM (couleurs jour/nuit, rayons, ombres, durées)
  deviennent des variables CSS et des jetons Tailwind 4 dans `resources/css/app.css`. Composants
  Blade génériques `x-ui.*` dans `resources/views/components/ui`.
- Police Archivo (variable, largeur et graisse) **auto-hébergée** en woff2, sous-ensemble latin
  (licence OFL, `resources/fonts/OFL-Archivo.txt`). Le chinois utilise la police du système.
- Pas de Fortify ni de Breeze : connexion, invitation et déconnexion tiennent en trois Actions du
  module Identity et réutilisent le courtier de mots de passe de Laravel. La double
  authentification fera l'objet de sa propre ADR : voir l'ADR 0005 (code par e-mail et appareil
  de confiance, sans TOTP).

## Conséquences

- Une seule dépendance de production ajoutée.
- La couleur de marque est une variable CSS : une autre organisation la change sans toucher au code.
