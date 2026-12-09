# 0001 — Monolithe modulaire, une installation par organisation

Statut : acceptée (7 déc. 2026)

## Contexte

NOGYM sera installé chez plusieurs organisations fitness, chacune avec sa marque, son
hébergement et ses données. nogymv2 a souffert d'un code sans frontières entre modules
(services de plus de 1 000 lignes, schémas empilés).

## Décision

- Une application Laravel 13 par organisation, une base par installation, pas de multi-tenant.
- Découpage interne en modules (`app/Modules/*`) avec dépendances à sens unique, vérifiées par
  des tests d'architecture.
- Cloisonnement des données par succursale (`branch_id`).
- Modules optionnels activés par une licence signée.

## Conséquences

- Simple à héberger et à isoler ; une fuite ne touche qu'une organisation.
- Les mises à jour se déploient installation par installation (automatisé par la CI).
- Si un jour un mode SaaS mutualisé est voulu, il faudra une nouvelle ADR (ajout d'un niveau
  au-dessus de l'organisation).
