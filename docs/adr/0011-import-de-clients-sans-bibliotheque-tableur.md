# 0011 — Import de clients : classeurs lus et écrits sans bibliothèque de tableur

Statut : acceptée (14 déc. 2026, module 1)

## Contexte

La fiche de cadrage du module Clients (décision 13) demande un import Excel ou CSV réservé à la
direction : colonnes reconnues toutes seules, aperçu des erreurs et des doublons avant de rien
créer, rapport à la fin, 5 000 lignes en moins d'une minute. La reprise des clients de nogymv2
passe par le même chemin (fiches, anciens codes à 13 chiffres, photos). Le serveur est un
hébergement mutualisé : pas de file d'attente, pas de processus long, une mémoire limitée.

La bibliothèque habituelle (PhpSpreadsheet) pèse plusieurs mégaoctets, tire d'autres paquets et
lit tout le classeur en objets ; on n'a besoin que des valeurs de la première feuille, et d'écrire
deux petits fichiers (le modèle et le rapport).

## Décision

### Lecture et écriture maison (`App\Support\Spreadsheet`)

- Un `.xlsx` est une archive ZIP de fichiers XML : `SpreadsheetReader` l'ouvre avec `ZipArchive`
  et `XMLReader` (extensions standard de PHP ; `zip` est ajoutée aux workflows CI et déploiement),
  trouve la première feuille par `workbook.xml` et ses liens, lit les textes partagés et les
  valeurs. Ni formules, ni macros, ni styles. Le `.xls` (format binaire ancien) est refusé avec
  un message qui demande d'enregistrer en `.xlsx` ou en CSV.
- Le CSV accepte les exports d'Excel français (point-virgule, Windows-1252, UTF-16 avec BOM) :
  séparateur et encodage sont devinés.
- Limites : 10 Mo à l'envoi, 20 000 lignes, 60 colonnes, 64 Mo de feuille décompressée (archive
  piégée). Le XML est lu sans accès réseau (`LIBXML_NONET`).
- `SpreadsheetWriter` écrit un classeur d'une feuille, cellules en texte (un numéro de téléphone
  ou un code à 13 chiffres ne devient jamais un nombre), en-tête en gras et figé, largeurs
  calculées. Vérifié en relisant les fichiers produits avec LibreOffice et openpyxl.

### L'import en trois temps

1. **Lecture** (`StartClientImport`) : la ligne des en-têtes est cherchée dans les 10 premières
   lignes ; chaque ligne est copiée dans `client_import_rows` (JSON). Le fichier n'est pas gardé.
2. **Vérification** (`AnalyzeClientImport`) : chaque ligne est classée (prête, déjà dans NOGYM,
   à corriger) avec les mêmes règles que l'inscription. Elle se relance à chaque changement de
   colonne ou de choix pour les doublons. Rien n'est créé.
3. **Import par paquets de 250** (`RunClientImport`) : le navigateur appelle le serveur paquet après
   paquet (barre de progression) ; aucune requête ne dépasse quelques secondes, et un import
   interrompu reprend là où il s'est arrêté. Chaque ligne est revérifiée au moment de créer.

Mesure sur l'aperçu (SQLite) : 5 000 lignes vérifiées en 3,9 s et importées en 14,6 s.

### Doublons : jamais la fiche d'un autre

Un même ancien code, ou les mêmes nom et date de naissance, désignent la même personne. Un même
téléphone ou e-mail ne la désigne qu'avec le même nom : une famille partage souvent un numéro.
Dans ce cas la fiche est créée à part, avec une remarque dans le rapport ; « Compléter les champs
vides » ne touche donc jamais la fiche de quelqu'un d'autre.

### Garde et effacement

Les lignes d'un import servent au rapport : elles sont effacées 30 jours plus tard, à l'import
suivant (pas de tâche planifiée). Les photos en lot sont réduites dans le navigateur (800 px)
puis passent par l'enregistrement habituel des photos (disque privé).

## Conséquences

- Aucune dépendance PHP ajoutée. Si un jour il faut lire des formules ou plusieurs feuilles, on
  réévaluera PhpSpreadsheet dans un nouvel ADR.
- L'extension `zip` doit être active sur le serveur (c'est le cas par défaut chez Infomaniak).
