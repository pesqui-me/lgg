# Architecture

## 1. Principes

- **Monolithe modulaire.** Une seule application Laravel, découpée en modules métier
  indépendants. Pas de microservices : une organisation = une installation = une base.
- **Une installation par organisation** (single-tenant). Pas de colonne `organization_id` :
  l'organisation est l'installation. Le cloisonnement se fait **par succursale** (`branch_id`).
- **Le métier ne dépend pas du framework d'affichage.** Les Actions ignorent Livewire, HTTP
  et la console : on peut les appeler depuis un écran, une API, une commande ou un job.
- **Les modules optionnels s'éteignent** sans casser le reste (licence + événements).
- **Les intégrations externes passent par des adaptateurs** (paiement, SMS, matériel d'accès,
  stockage) derrière une interface du module concerné.

## 2. Les modules

| Module | Rôle | Dépend de |
|---|---|---|
| `Organization` | Organisation, succursales, horaires, réglages | — |
| `Identity` | Personnel, rôles, permissions, 2FA, affectations par succursale | Organization |
| `Licensing` | Lecture et vérification de la clé de licence, modules autorisés | — |
| `Notifications` | Catalogue d'événements, règles par niveau, canaux, centre « à traiter » ([NOTIFICATIONS.md](NOTIFICATIONS.md)) | Organization, Identity (événements de tous les modules) |
| `Catalog` | Offres, prix par succursale, règles d'accès par défaut | Organization |
| `Clients` | Personnes (clients), code unique, consentements | Organization |
| `Entitlements` | Droits d'accès, pauses, annulations | Clients, Catalog |
| `Inventory` | Produits vendus au comptoir, stock par salle (somme de mouvements), réceptions, inventaires, alertes | Organization, Identity |
| `Sales` | Commandes, lignes (formules et produits, client de passage), remises, remboursements, reçus | Catalog, Clients, Entitlements, Inventory (contrat `Stock`) |
| `Payments` | Encaissements, prestataires en ligne, webhooks | Sales |
| `Finance` | Comptes, écritures, journées de caisse, catégories, rapports | Payments (par événements) |
| `Access` | Points d'accès, identifiants, passages, visites | Clients, Entitlements |
| `Referral` | Programme de parrainage, parrainages, récompenses | Clients, Sales (par événements) |
| `Site` | Site public, pages, médias, Studio du site | Catalog, Organization |
| `Portal` | Espace client | Clients, Entitlements, Sales, Payments |
| `Reporting` | Tableaux de bord transverses (lecture seule) | tous, en lecture via contrats |

Règle de dépendance : **un module ne dépend que de modules plus haut dans le tableau**, et
seulement via leurs `Contracts/` ou leurs événements. Pas de cycle. Un test d'architecture
(Pest `arch()`) le vérifie à chaque CI.

## 3. Arborescence

```
nogym/
├── app/
│   ├── Modules/
│   │   └── Sales/                       # un dossier par module, même forme partout
│   │       ├── Actions/                 # CreateOrder.php, RefundPayment.php … (logique métier)
│   │       ├── Contracts/               # interfaces publiques exposées aux autres modules
│   │       ├── Data/                    # objets de données immuables (entrées/sorties)
│   │       ├── Enums/                   # OrderStatus.php …
│   │       ├── Events/                  # OrderPaid.php … (faits passés, au passé)
│   │       ├── Exceptions/
│   │       ├── Http/
│   │       │   ├── Controllers/         # API et webhooks uniquement
│   │       │   └── Requests/
│   │       ├── Jobs/
│   │       ├── Listeners/               # réactions aux événements d'autres modules
│   │       ├── Livewire/                # écrans de gestion du module
│   │       ├── Models/
│   │       ├── Policies/
│   │       ├── Queries/                 # lectures complexes (listes, rapports)
│   │       ├── Database/
│   │       │   ├── Migrations/
│   │       │   ├── Factories/
│   │       │   └── Seeders/
│   │       ├── Resources/
│   │       │   ├── lang/{fr,en,zh,de,es}/sales.php
│   │       │   └── views/               # vues Blade, préfixe sales::
│   │       ├── routes/{web,api}.php
│   │       └── SalesServiceProvider.php # enregistre routes, vues, migrations, policies, événements
│   ├── Support/                         # briques techniques partagées, sans métier
│   │   ├── Money/                       # Money, Currency, MoneyCast
│   │   ├── Branches/                    # BelongsToBranch, BranchContext
│   │   ├── I18n/                        # HasTranslations, formatage intl
│   │   ├── Audit/                       # journal d'audit
│   │   └── Ui/                          # composants Blade génériques
│   └── Providers/
├── bootstrap/
├── config/                              # un fichier par module si nécessaire (sales.php …)
├── database/                            # migrations du socle Laravel uniquement
├── docs/
├── lang/{fr,en,zh,de,es}/               # textes communs (validation, interface générale)
├── public/
├── resources/
│   ├── css/
│   │   ├── app.css                      # gestion
│   │   └── site.css                     # site public
│   ├── js/
│   │   ├── app.js
│   │   └── site/                        # animations du site public (GSAP)
│   └── views/
│       ├── components/                  # design system : x-ui.button, x-ui.card …
│       └── layouts/                     # admin, site, portal
├── routes/                              # routes communes (santé, langues)
└── tests/
    ├── Arch/                            # règles d'architecture vérifiées automatiquement
    ├── Feature/<Module>/
    └── Unit/<Module>/
```

Un nouveau module se crée avec `php artisan make:module <Nom>` (commande maison du socle) qui
génère exactement cette forme et l'enregistre.

## 4. Le chemin d'une requête

```
Écran Livewire / Contrôleur API / Commande / Job
        │  valide l'entrée (FormRequest ou règles Livewire) → objet Data
        ▼
     Action (transaction, autorisation métier, règles)
        │  écrit via les Modèles de SON module
        │  émet un Événement (après commit)
        ▼
  Listeners des autres modules (Finance, Referral, Access…)
```

- Une Action ouvre la transaction si elle écrit plusieurs lignes.
- Les événements sont émis **après commit** (`ShouldDispatchAfterCommit`).
- Les lectures pour les écrans passent par des `Queries/` (pas de logique de liste dans Livewire).
- Une Action = une intention (`SellOrder`, `CloseCashDay`…), moins de 150 lignes, un test.
  Pas de « service » qui regroupe un module entier.
- Aucun cron de réparation : les statuts se calculent à la lecture ; le planificateur ne sert
  qu'aux rappels, résumés et clôtures oubliées.
- Les réglages se lisent en cascade personne → succursale → organisation → défaut
  ([SETTINGS.md](SETTINGS.md)).

## 5. Succursales

- `BranchContext` contient la succursale courante (choisie à la connexion pour le personnel,
  déduite de l'achat pour le client).
- Les modèles concernés utilisent le trait `BelongsToBranch` : scope global + remplissage
  automatique de `branch_id`.
- Les rôles « propriétaire » et « direction » voient toutes les succursales via une vue
  consolidée explicite, jamais en désactivant le scope dans un écran ordinaire.

## 6. Licence

- Clé signée Ed25519 par l'éditeur (hors application). L'application ne contient que la clé
  publique. La clé porte : identifiant d'installation, domaine, modules, nombre de succursales,
  date de fin.
- `Licence::allows(Module::Access)` est appelé dans le ServiceProvider de chaque module
  optionnel (routes et menus non chargés si refusé) et dans les Policies.
- Expiration : 15 jours de grâce, puis lecture seule. Aucune donnée n'est jamais bloquée en lecture.

## 7. Intégrations

| Besoin | Interface | Adaptateurs prévus |
|---|---|---|
| Paiement en ligne | `Payments\Contracts\PaymentGateway` | FedaPay, KkiaPay, Stripe |
| SMS / WhatsApp | `Support\Messaging\Channel` | à choisir |
| Matériel d'accès | `Access\Contracts\AccessDevice` | QR caméra, lecteur badge, terminaux biométriques |
| Stockage fichiers | disques Laravel | local, S3 compatible |
| Pont nogymv2 (V1) | `Sales\Contracts\LegacySalesBridge` | HTTP signé vers nogymv2 |

Chaque adaptateur a un faux (`Fake…`) utilisé dans les tests. Aucun test n'appelle un vrai
service externe.

## 8. Front

- **Gestion et espace client** : Blade + Livewire 4 + Alpine, Tailwind 4, composants `x-ui.*`.
- **Site public** : Blade rendu côté serveur (SEO), Alpine + GSAP/ScrollTrigger pour l'animation,
  médias responsives, vidéo seulement si la connexion le permet, `prefers-reduced-motion` respecté.
- Deux bundles Vite séparés (`app`, `site`) pour que le site public reste léger.
- Couleurs de marque en variables CSS issues des réglages de l'organisation : rien n'est
  propre à Let's Go dans le code.
