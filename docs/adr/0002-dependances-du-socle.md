# 0002 — Dépendances du socle (phase 0)

Statut : proposée (9 déc. 2026)

## Contexte

La règle 13 demande une ADR pour toute nouvelle dépendance. Le socle part du squelette officiel
Laravel 13 et ajoute les outils qualité prévus dans `docs/PHASES.md`.

## Décision

PHP (Composer) :

| Paquet | Rôle | Environnement |
|---|---|---|
| `laravel/framework` ^13, `laravel/tinker` | cadre applicatif (squelette officiel) | production |
| `pestphp/pest` ^4, `pestphp/pest-plugin-laravel` ^4 | tests, tests d'architecture, exécution parallèle | dev |
| `larastan/larastan` ^3 | analyse statique niveau 8 | dev |
| `laravel/pint`, `laravel/pail`, `laravel/pao`, `nunomaduro/collision`, `mockery/mockery`, `fakerphp/faker` | outillage du squelette officiel | dev |

JavaScript (npm, dev uniquement) : `vite`, `laravel-vite-plugin`, `tailwindcss` 4 et
`@tailwindcss/vite` (squelette officiel). Le plugin de polices distantes du squelette est retiré :
les polices seront auto-hébergées (le site doit rester rapide en 3G et ne rien charger d'un tiers).

Aucune dépendance de production hors Laravel. Livewire 4, Rector et GSAP arriveront chacun avec
l'ADR de la phase qui les utilise.

## Conséquences

- `composer lint`, `composer analyse`, `composer test` sont les trois portes de la CI.
- La monnaie (`App\Support\Money`) et la licence (`App\Modules\Licensing`) n'utilisent que les
  extensions PHP `intl` et `sodium`, déjà exigées par la CI et présentes chez Infomaniak.
