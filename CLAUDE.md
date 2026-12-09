# Règles du dépôt NOGYM

Ce fichier est lu par chaque développeur et chaque agent avant de toucher au code.
Les détails sont dans `docs/`. En cas de doute : la règle la plus stricte s'applique.

## Les 15 règles

1. **Un module = un dossier** sous `app/Modules/<Module>`. Un module ne touche jamais aux tables
   d'un autre : il passe par le contrat public (`Contracts/`) ou par un événement.
2. **La logique métier vit dans des Actions** (`Actions/VerbeNom.php`, une méthode `handle`).
   Jamais dans un contrôleur, un composant Livewire, un modèle ou une commande.
3. **Les contrôleurs et composants Livewire sont minces** : valider, appeler une Action, répondre.
4. **L'argent est un entier en unités mineures** (`amount_minor` + `currency` ISO 4217) et passe par
   la classe `Money`. Jamais de `float`, jamais de `decimal` manipulé à la main.
5. **Les écritures financières sont en ajout seul** (`ledger_entries`) : on corrige par une
   écriture inverse, on ne modifie ni ne supprime jamais.
6. **Toute donnée de succursale porte `branch_id`** et est lue via le scope `BelongsToBranch`.
   Un test vérifie qu'un gestionnaire ne voit pas une autre succursale.
7. **Les statuts dérivés ne sont pas stockés** (ex. droit d'accès actif/expiré) : ils se calculent
   à partir des dates. Pas de cron pour « faire passer » un statut.
8. **Aucun texte en dur** dans les vues ou le code : `__('module.cle')`, 5 langues
   (fr, en, zh, de, es). Les contenus saisis par le client sont des colonnes JSON traduisibles.
9. **Dates en UTC en base**, affichées dans le fuseau de la succursale.
10. **Une migration publiée ne se modifie jamais.** On ajoute une nouvelle migration.
11. **Chaque Action a un test.** Une PR sans test pour un comportement métier est refusée.
12. **`declare(strict_types=1);`**, types partout, Larastan niveau 8 et Pint sans erreur avant merge.
13. **Pas de nouvelle dépendance** sans ADR dans `docs/adr/`.
14. **Aucune donnée de production** (abc, fds ou futur client) dans le dépôt, les tests ou les seeds.
    Les données d'exemple sont fictives.
15. **Les modules optionnels se désactivent par la licence** : tout point d'entrée d'un module passe
    par `Licence::allows(Module::X)`.

## Avant d'ouvrir une PR

```bash
composer lint      # Pint
composer analyse   # Larastan
composer test      # Pest (parallèle)
```

Branches : `feat/…`, `fix/…`, `chore/…`, `docs/…` vers `main`. Commits au format Conventional Commits.
