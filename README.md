# NOGYM — Le Fitness Multiculturel

Logiciel de gestion fitness tout-en-un, installé **une fois par organisation cliente**
(un déploiement, une base, la marque du client). Il réunit :

- le **site public** de l'organisation (vitrine animée + paiement en ligne) ;
- l'**espace de gestion** (ventes, trésorerie, contrôle d'accès, clients, parrainage…) ;
- l'**espace client** (abonnements, paiements, QR d'accès, parrainage).

Premier client : **Let's Go Gym** (Bénin), aujourd'hui sur `nogymv2` (GitLab), que NOGYM
remplacera progressivement, succursale par succursale.

## Documents de référence

| Document | Contenu |
|---|---|
| [CLAUDE.md](CLAUDE.md) | Règles courtes et non négociables pour toute personne ou agent qui code ici |
| [docs/PHASES.md](docs/PHASES.md) | Découpage du projet en phases livrables |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Architecture applicative et arborescence des dossiers |
| [docs/DATABASE.md](docs/DATABASE.md) | Modèle de données et règles de base de données |
| [docs/CONVENTIONS.md](docs/CONVENTIONS.md) | Conventions de code, nommage, tests, Git |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Environnements, déploiement continu vers Infomaniak |
| [docs/adr/](docs/adr/) | Décisions d'architecture (une décision = un fichier) |

Cadrage produit complet : https://claude.ai/artifact/8sZMDD1MFpaB18YHZ7jZfd

## Pile technique

PHP 8.4 (Laravel 13 exige 8.3+, Infomaniak propose 8.5) · Laravel 13 · Livewire 4 · Alpine.js · Tailwind CSS 4 · Vite · MariaDB 10.6+ / MySQL 8 ·
Pest · Larastan (niveau 8) · Pint · GSAP (site public uniquement).
