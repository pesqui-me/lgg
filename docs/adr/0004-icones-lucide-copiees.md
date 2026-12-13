# 0004 — Icônes Lucide copiées dans le code

Statut : acceptée (13 déc. 2026, module 0)

## Contexte

La direction artistique (8 déc. 2026) retient les icônes Lucide : trait de 24 × 24, couleur du
texte. Le module 0 en a besoin dans le menu, la page des réglages et les écrans d'accueil. Les
paquets disponibles (`lucide-static`, `blade-lucide-icons`) ajouteraient une dépendance pour une
trentaine de tracés.

## Décision

- Les tracés utilisés sont **copiés** dans `App\Support\Ui\Icons` (un tableau nom → tracés SVG) et
  affichés par le composant `<x-ui.icon name="…" />`. Aucune dépendance ajoutée.
- La licence ISC de Lucide est jointe dans `resources/icons/LICENSE-lucide.txt`.
- Une icône inconnue lève une exception : une faute de frappe casse un test, pas l'écran en
  production. Un test vérifie que chaque entrée de menu utilise une icône connue.
- On ajoute une icône au tableau quand un écran en a besoin, en reprenant le tracé de Lucide.

## Conséquences

- Pas de mise à jour automatique des icônes : c'est voulu, l'apparence ne change pas sans nous.
- Les icônes restent décoratives (`aria-hidden`) : le sens est porté par le texte ou par
  l'`aria-label` du bouton.
