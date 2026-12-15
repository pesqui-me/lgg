# Base de données

Cible : MariaDB 10.6+ (Infomaniak) et MySQL 8. Tests sur MariaDB en CI, jamais seulement sur SQLite.

## 1. Règles générales

| Sujet | Règle |
|---|---|
| Tables | anglais, `snake_case`, **pluriel** : `orders`, `order_lines`, `ledger_entries` |
| Colonnes | `snake_case`, singulier ; booléens en `is_` / `has_` ; dates en `_at` (instant) ou `_on` (jour) |
| Clé primaire | `id` BIGINT auto-incrément. Les objets exposés à l'extérieur ont en plus `public_id` (ULID) |
| Clés étrangères | `<table_singulier>_id`, contrainte réelle, `restrictOnDelete` par défaut |
| Argent | `amount_minor` BIGINT signé + `currency` CHAR(3). Jamais de `float` ni `decimal` |
| Quantités, durées | entiers (`duration_days`, `sessions_count`) |
| Instants | `TIMESTAMP` en UTC ; fuseau porté par la succursale (`branches.timezone`) |
| Jours calendaires | `DATE` (`starts_on`, `ends_on`) : un droit d'accès est défini en jours locaux |
| Énumérations | `VARCHAR(32)` + Enum PHP adossé. Jamais de type `ENUM` SQL (migrations pénibles) |
| Textes traduisibles | colonne `JSON` `{ "fr": "...", "en": "..." }` via `HasTranslations` |
| Réglages souples | colonne `settings` JSON **validée par un objet Data**, jamais lue en tableau brut |
| Horodatage | `created_at`, `updated_at` sur toutes les tables, sauf tables en ajout seul (`created_at` seul) |
| Suppression | `deleted_at` (soft delete) pour les référentiels (offres, clients, personnel). Jamais sur les écritures financières, passages ou paiements |
| Auteur | `created_by` (staff) sur toute écriture métier saisie par une personne |
| Index | chaque clé étrangère ; chaque colonne de filtre d'écran ; nom explicite `idx_<table>_<colonnes>` |

## 2. Cloisonnement par succursale

- Toute table de données opérationnelles porte `branch_id` NOT NULL (ventes, caisses, passages,
  droits d'accès…). Seuls les référentiels d'organisation (`people`, `offers`, `staff`) n'en ont pas.
- Index composés commençant par `branch_id` pour les écrans de liste (`branch_id, created_at`).

## 3. Ajout seul (append-only)

Tables jamais modifiées ni supprimées après insertion : `ledger_entries`, `payments`,
`access_events`, `audit_logs`, `entitlement_events`.

- Correction = nouvelle ligne inverse avec `reverses_id`.
- Le modèle Eloquent lève une exception sur `update` et `delete`.
- Le solde d'un compte = somme des écritures (avec un instantané journalier pour la rapidité).

## 4. Statuts dérivés

On stocke les **faits** (dates, événements), on **calcule** les états :

- Droit d'accès : `starts_on`, `base_ends_on`, somme des jours de pause, `cancelled_at`
  → `EntitlementStatus` calculé (programmé, actif, en pause, expiré, épuisé, annulé).
- Commande : payée si la somme des paiements nets ≥ total.
- Prix d'une offre : `offer_prices` garde le prix du jour et, s'il y en a un, le prochain prix
  (`next_amount_minor`, `next_from`). Le prix vendu se lit dans la date du jour de la succursale ;
  la prochaine écriture du prix range un prochain prix dont le jour est passé.
- Meilleur prix d'un client : jamais stocké. Il se calcule à la vente à partir du prix public du
  jour, des tarifs réservés de l'offre (`offer_rates`, `offer_rate_prices`) et de ce que le client
  peut faire valoir aujourd'hui (convention en cours, pièce justificative pas expirée). La ligne de
  vente fige le résultat (`unit_price_minor`, `list_price_minor`, `price_rule`, `price_label`).

Un statut peut être mis en cache dans une colonne **uniquement** s'il est recalculé par
l'Action qui change les faits, jamais par un cron.

## 5. Modèle de données cible (vue d'ensemble)

```
organization (1 ligne)          branches ─┬─ staff_assignments ── staff
                                          ├─ offer_prices ── offer_durations ── offers ─┬─ offer_events
                                          │                        │              └─ offer_rates
                                          │                        └──── offer_rate_prices ─┘
licence (fichier, pas une table)          ├─ cash_days
                                          ├─ access_points ── access_events ── visits
people ─┬─ credentials (qr, barcode, badge, fingerprint_ref, face_ref)
        ├─ entitlements ─┬─ pauses
        │                └─ entitlement_events
        ├─ orders ── order_lines (→ offer, → entitlement créé)
        │     └─ payments ── refunds
        ├─ referrals (parrain, filleul) ── referral_rewards
        └─ consents
accounts ── ledger_entries (→ category, → payment | expense | transfer)
categories
media, pages, page_sections (site public)
audit_logs
```

Détail des tables : chaque module documente les siennes dans ses migrations (commentaires de
colonnes obligatoires) ; ce fichier ne garde que la vue d'ensemble et les règles.

## 6. Migrations

- Dans le module : `app/Modules/<Module>/Database/Migrations`.
- Nom : `YYYY_MM_DD_HHMMSS_<verbe>_<objet>.php` (`create_orders_table`, `add_public_id_to_people`).
- **Jamais modifiée une fois mergée sur `main`.** On ajoute une migration.
- Changement risqué (renommage, colonne obligatoire sur table remplie) = 3 étapes :
  ajouter → remplir / écrire dans les deux → retirer l'ancien, sur des déploiements séparés.
- `down()` est écrit, mais en production on ne revient jamais en arrière : on corrige en avant.
- Le déploiement exécute `migrate --force` ; une migration doit tenir en moins de 30 s sur les
  volumes de Let's Go (sinon commande de reprise dédiée).

## 7. Données d'exemple et import

- Seeders : données **fictives** uniquement (`DemoSeeder` : 2 succursales, offres, clients factices).
- L'import nogymv2 est une commande (`nogym:import-legacy`) qui lit une base source donnée en
  paramètre ; elle n'est jamais lancée en CI sur de vraies données.
