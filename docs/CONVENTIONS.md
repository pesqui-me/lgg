# Conventions de code

## 1. PHP

- `declare(strict_types=1);` en tête de chaque fichier. Classes `final` par défaut.
- Types de paramètres, de retour et de propriétés partout. `readonly` pour les objets de données.
- Style : **Pint** (preset `laravel`). Analyse : **Larastan niveau 8**. Modernisation : **Rector**.
- Pas de `helpers` globaux maison : une classe dans `app/Support`.
- Pas de façade dans les Actions : injection par le constructeur (testable). Les façades restent
  permises dans les routes, vues et ServiceProviders.

## 2. Nommage

| Élément | Forme | Exemple |
|---|---|---|
| Action | Verbe + Nom, une méthode `handle()` | `CreateOrder`, `PauseEntitlement` |
| Objet de données | Nom + `Data` | `CreateOrderData` |
| Événement | Nom + verbe au passé | `OrderPaid`, `EntitlementPaused` |
| Listener | ce qu'il fait | `RecordPaymentInLedger` |
| Query | `Get`/`List` + objet | `ListBranchSales`, `GetCashDaySummary` |
| Enum | singulier | `PaymentMethod`, `EntitlementStatus` |
| Livewire | écran ou bloc | `Sales\Livewire\OrderList`, `OrderForm` |
| Policy | Modèle + `Policy` | `OrderPolicy` |
| Permission | `module.action` | `sales.refund`, `finance.close_cash_day` |
| Clé de traduction | `module.ecran.element` | `sales.order_form.submit` |
| Route | `module.ressource.action` | `sales.orders.index` |
| Config | `config/<module>.php` | `config('payments.gateways')` |

Code, base et clés en **anglais**. Textes affichés en 5 langues via les fichiers `lang`.
Commentaires et documentation en français.

## 3. Une Action type

```php
<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Data\PauseEntitlementData;
use App\Modules\Entitlements\Events\EntitlementPaused;
use App\Modules\Entitlements\Exceptions\PauseQuotaExceeded;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\Pause;
use Illuminate\Database\DatabaseManager;

final class PauseEntitlement
{
    public function __construct(private DatabaseManager $db) {}

    public function handle(Entitlement $entitlement, PauseEntitlementData $data): Pause
    {
        if (! $entitlement->canBePausedOn($data->startsOn)) {
            throw PauseQuotaExceeded::for($entitlement);
        }

        return $this->db->transaction(function () use ($entitlement, $data): Pause {
            $pause = $entitlement->pauses()->create($data->toAttributes());

            event(new EntitlementPaused($entitlement, $pause));

            return $pause;
        });
    }
}
```

## 4. Modèles Eloquent

- Pas de logique métier qui écrit ; seulement relations, casts, scopes, accesseurs simples.
- `$fillable` explicite (jamais `$guarded = []`).
- `Model::shouldBeStrict()` actif hors production (lazy loading, attributs inconnus).
- Casts : `Money` via `MoneyCast`, enums via casts natifs, dates en `immutable_date(time)`.

## 5. Livewire et vues

- Un composant = un écran ou un bloc autonome. Pas plus de ~150 lignes : au-delà, découper.
- Le composant appelle une Action ou une Query, rien d'autre (pas de `Model::where` dans un composant).
- Autorisation dans chaque méthode publique (`$this->authorize(...)`).
- Composants Blade du design system : `x-ui.button`, `x-ui.input`, `x-ui.table`, `x-ui.modal`…
  On ne réécrit pas un bouton dans une vue.
- Aucune couleur en dur : jetons Tailwind (`bg-brand`, `text-muted`), alimentés par la marque.
- Accessibilité : labels, focus visible, contrastes AA, navigation clavier.

## 6. Tests (Pest)

- **Chaque Action** : test des cas nominaux et des refus métier.
- **Chaque Policy** : un gestionnaire d'une autre succursale est refusé.
- **Tests d'architecture** (`tests/Arch`) : dépendances entre modules, pas de façade dans les
  Actions, `strict_types`, pas de `dd`/`dump`, modèles en ajout seul non modifiables.
- Factories pour toutes les entités ; faux adaptateurs pour paiements, SMS, matériel.
- Base MariaDB en CI ; tests parallèles. Couverture visée ≥ 80 % sur `Actions/` et `Support/`.

## 7. Git et PR

- `main` est toujours déployable. Travail sur `feat/<sujet>`, `fix/<sujet>`, `chore/`, `docs/`.
- Commits **Conventional Commits** : `feat(sales): rembourser une ligne de commande`.
- PR courte (< 400 lignes hors migrations générées), une intention par PR, description avec
  « Pourquoi », « Quoi », « Comment tester ».
- Merge en squash. CI verte obligatoire (lint, analyse, tests, build front).
- Chaque merge sur `main` est une mise en production : `main` doit toujours être prêt à partir.

## 8. Sécurité

- Secrets uniquement dans `.env` du serveur et dans les secrets GitHub. Jamais dans le dépôt.
- Webhooks de paiement : signature vérifiée, traitement idempotent (`provider_event_id` unique).
- Données sensibles (biométrie, pièces d'identité) : on ne stocke que des références de gabarits,
  jamais d'image ; consentement enregistré.
- Journal d'audit sur toute action financière, d'accès ou de droits du personnel.
- Limitation de débit sur la connexion, le tunnel d'achat et l'API.

## 9. Décisions d'architecture (ADR)

Toute décision structurante (nouvelle dépendance, changement de règle ci-dessus) = un fichier
`docs/adr/NNNN-titre.md` : contexte, décision, conséquences. On ne réécrit pas une ADR acceptée ;
on en écrit une nouvelle qui la remplace.
