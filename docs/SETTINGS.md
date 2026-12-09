# Réglages en cascade

Validé le 9 décembre 2026 (étude nogymv2, point 2).

Chaque réglage est **déclaré une fois** par son module : clé, type, valeur par défaut, niveau le
plus bas où on peut le changer, permission requise. L'écran Réglages (unique) se construit à
partir de ces déclarations.

| Niveau | Qui le change | Exemples |
|---|---|---|
| Installation | l'éditeur, par la licence et le `.env` | modules autorisés, nombre de succursales, clés des prestataires |
| Organisation | propriétaire | langues, devise, fuseau par défaut, règles de parrainage, modèles de messages |
| Succursale | gérant de la succursale | horaires, prix, seuil de validation des dépenses, heure de clôture auto, numéro WhatsApp |
| Personne | chaque membre du personnel ou client | langue, canaux de notification, heures calmes |

## Lecture

La valeur lue est toujours la plus proche : **personne → succursale → organisation → défaut du
module**. Une seule API : `Settings::get('finance.expense_approval_threshold', branch: $b)`.

## Écran

- Affiche la provenance de chaque valeur (« hérité de l'organisation »).
- « Revenir à la valeur héritée » en un clic (suppression de la surcharge).
- Chaque changement est inscrit au journal d'audit et émet `SettingChanged`.

## Stockage

Une table `settings` (`scope_type`, `scope_id`, `key`, `value` JSON) ; les valeurs sont
validées et typées par la déclaration du réglage avant écriture. Aucune valeur métier dans
`config/` ni dans le `.env` hors niveau Installation.
